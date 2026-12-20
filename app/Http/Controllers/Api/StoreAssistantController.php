<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatSession;
use App\Models\ChatSetting;
use App\Models\Store;
use App\Models\StoreFaq;
use App\Services\PlanService;
use App\Services\StoreAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreAssistantController extends Controller
{
    public function __construct(private StoreAccess $access, private PlanService $plans) {}

    public function publicConfig(string $slug)
    {
        $store = Store::where('slug', $slug)->where('status', 'published')->with(['chatSettings','settings'])->firstOrFail();
        $starter = $this->plans->enabled($store, 'assistant');
        $enabled = $starter && ($store->chatSettings?->enabled ?? true);
        return response()->json([
            'enabled' => $enabled,
            'direct_contact_enabled' => $starter,
            'greeting' => $store->chatSettings?->greeting ?: 'Hi! How can I help you with our products today?',
            'quick_replies' => $enabled ? $this->quickReplies() : [],
            'handoff' => $starter ? $this->handoff($store) : ['messenger_url'=>null,'whatsapp_number'=>null],
        ]);
    }

    public function respond(Request $request, string $slug)
    {
        $store = Store::where('slug', $slug)->where('status', 'published')
            ->with(['chatSettings', 'settings', 'faqs' => fn ($q) => $q->where('active', true)])
            ->firstOrFail();
        abort_unless($this->plans->enabled($store, 'assistant'), 403, 'The Smart Store Assistant is available on Starter.');
        abort_if($store->chatSettings && ! $store->chatSettings->enabled, 403, 'The store assistant is currently unavailable.');

        $data = $request->validate([
            'visitor_id' => ['required', 'uuid'],
            'session_id' => ['nullable', 'uuid'],
            'product_id' => ['nullable', 'integer'],
            'intent' => ['nullable', Rule::in(['product_details','price','ordering','payment','delivery','contact','faq'])],
            'message' => ['nullable', 'string', 'max:500', 'required_without:intent'],
        ]);
        $visitorHash = hash_hmac('sha256', $data['visitor_id'], config('app.key'));
        $product = null;
        if (! empty($data['product_id'])) {
            $product = $store->products()->with(['variations','category'])->whereKey($data['product_id'])
                ->where('is_active', true)->where('plan_locked', false)->first();
            abort_unless($product, 422, 'This product is no longer available.');
        }

        $session = null;
        if (! empty($data['session_id'])) {
            $session = $store->chatSessions()->whereKey($data['session_id'])->where('visitor_hash', $visitorHash)->first();
        }
        $session ??= $store->chatSessions()->create([
            'visitor_hash' => $visitorHash,
            'product_id' => $product?->id,
            'status' => 'active',
            'last_message_at' => now(),
        ]);

        $intent = $data['intent'] ?? 'faq';
        $customerMessage = trim($data['message'] ?? Str::headline($intent));
        [$reply, $resolved, $resolvedIntent] = $this->answer($store, $intent, $customerMessage, $product);
        $session->messages()->create(['sender'=>'customer','intent'=>$resolvedIntent,'message'=>$customerMessage,'resolved'=>true,'product_id'=>$product?->id]);
        $session->messages()->create(['sender'=>'assistant','intent'=>$resolvedIntent,'message'=>$reply,'resolved'=>$resolved,'product_id'=>$product?->id]);
        $session->update([
            'product_id' => $product?->id ?: $session->product_id,
            'status' => $resolved ? 'active' : 'handed_off',
            'last_intent' => $resolvedIntent,
            'last_message_at' => now(),
        ]);

        return response()->json([
            'session_id' => $session->id,
            'reply' => $reply,
            'resolved' => $resolved,
            'intent' => $resolvedIntent,
            'quick_replies' => $this->quickReplies(),
            'handoff' => $this->handoff($store),
        ]);
    }

    public function ownerShow(Request $request, int $store)
    {
        $owned = $this->starterStore($request, $store);
        $settings = $owned->chatSettings()->firstOrCreate([], []);
        foreach (ChatSetting::replyDefaults() as $key => $value) {
            if (! $settings->{$key}) $settings->setAttribute($key, $value);
        }
        $since = now()->subDays($settings->history_days ?: 30);
        $sessions = $owned->chatSessions()->where('created_at', '>=', $since);
        $messages = DB::table('chat_messages')->join('chat_sessions', 'chat_sessions.id', '=', 'chat_messages.session_id')
            ->where('chat_sessions.store_id', $owned->id)->where('chat_messages.created_at', '>=', $since);
        $popular = (clone $messages)->where('sender', 'customer')->whereNotNull('intent')
            ->select('intent', DB::raw('COUNT(*) as total'))->groupBy('intent')->orderByDesc('total')->limit(5)->get();
        $recent = $owned->chatSessions()->with([
            'product:id,name',
            'messages' => fn ($query) => $query->latest()->limit(6),
        ])->where('created_at', '>=', $since)->latest('last_message_at')->limit(20)->get();
        return response()->json([
            'settings' => $settings,
            'faqs' => $owned->faqs()->get(),
            'analytics' => [
                'days' => $settings->history_days ?: 30,
                'conversations' => (clone $sessions)->count(),
                'customer_messages' => (clone $messages)->where('sender', 'customer')->count(),
                'handoffs' => (clone $sessions)->where('status', 'handed_off')->count(),
                'unresolved' => (clone $messages)->where('sender', 'assistant')->where('resolved', false)->count(),
                'popular_intents' => $popular,
            ],
            'conversations' => $recent,
        ]);
    }

    public function updateSettings(Request $request, int $store)
    {
        $owned = $this->starterStore($request, $store);
        $data = $request->validate([
            'enabled'=>['sometimes','boolean'], 'greeting'=>['sometimes','string','max:240'],
            'fallback_message'=>['sometimes','string','max:500'], 'payment_instructions'=>['nullable','string','max:3000'],
            'delivery_instructions'=>['nullable','string','max:3000'], 'messenger_url'=>['nullable','url','max:500'],
            'whatsapp_number'=>['nullable','string','max:50'], 'history_days'=>['sometimes','integer','min:7','max:365'],
            'product_details_reply'=>['sometimes','string','max:3000'], 'price_reply'=>['sometimes','string','max:3000'],
            'ordering_reply'=>['sometimes','string','max:3000'], 'payment_reply'=>['sometimes','string','max:3000'],
            'delivery_reply'=>['sometimes','string','max:3000'], 'contact_reply'=>['sometimes','string','max:3000'],
        ]);
        return response()->json($owned->chatSettings()->updateOrCreate([], $data)->fresh());
    }

    public function storeFaq(Request $request, int $store)
    {
        $owned = $this->starterStore($request, $store);
        $data = $this->faqData($request);
        $data['position'] ??= ((int) $owned->faqs()->max('position')) + 1;
        return response()->json($owned->faqs()->create($data), 201);
    }

    public function updateFaq(Request $request, int $store, int $faq)
    {
        $owned = $this->starterStore($request, $store);
        $item = $owned->faqs()->whereKey($faq)->firstOrFail();
        $item->update($this->faqData($request, true));
        return response()->json($item->fresh());
    }

    public function destroyFaq(Request $request, int $store, int $faq)
    {
        $owned = $this->starterStore($request, $store);
        $owned->faqs()->whereKey($faq)->firstOrFail()->delete();
        return response()->noContent();
    }

    private function starterStore(Request $request, int $id): Store
    {
        $store = $this->access->find($request->user(), $id);
        abort_unless($this->plans->enabled($store, 'assistant'), 403, 'The Smart Store Assistant requires Starter.');
        return $store;
    }

    private function faqData(Request $request, bool $partial = false): array
    {
        return $request->validate([
            'question' => [$partial ? 'sometimes' : 'required','string','max:300'],
            'answer' => [$partial ? 'sometimes' : 'required','string','max:3000'],
            'keywords' => ['nullable','string','max:500'], 'position'=>['sometimes','integer','min:0','max:65000'],
            'active'=>['sometimes','boolean'],
        ]);
    }

    private function answer(Store $store, string $intent, string $message, $product): array
    {
        $settings = $store->chatSettings;
        $contact = $store->settings;
        $defaults = ChatSetting::replyDefaults();
        $normalized = Str::lower($message);
        if ($intent === 'faq') {
            $faq = $store->faqs->sortByDesc(function ($faq) use ($normalized) {
                $terms = preg_split('/[\s,]+/', Str::lower($faq->question.' '.$faq->keywords), -1, PREG_SPLIT_NO_EMPTY);
                return collect($terms)->filter(fn ($term) => strlen($term) > 2 && str_contains($normalized, $term))->count();
            })->first(function ($faq) use ($normalized) {
                $terms = preg_split('/[\s,]+/', Str::lower($faq->question.' '.$faq->keywords), -1, PREG_SPLIT_NO_EMPTY);
                return collect($terms)->contains(fn ($term) => strlen($term) > 2 && str_contains($normalized, $term));
            });
            if ($faq) return [$faq->answer, true, 'faq'];
            foreach (['price','order','payment','delivery','contact'] as $word) {
                if (str_contains($normalized, $word)) return $this->answer($store, $word === 'order' ? 'ordering' : $word, $message, $product);
            }
        }
        $variations = $product?->variations ?? collect();
        $currency = $contact?->currency_symbol ?: '₱';
        $variationNames = $variations->pluck('name')->filter()->join(', ');
        $variationList = $variations->map(fn ($variation) => "• {$variation->name}: {$currency}".number_format($variation->price, 2))->join("\n");
        $lowestPrice = $variations->isNotEmpty() ? $variations->min('price') : $product?->price;
        $contactList = collect([
            $contact?->contact_email ? "• Email: {$contact->contact_email}" : null,
            $contact?->phone ? "• Phone: {$contact->phone}" : null,
            $settings?->whatsapp_number ? "• WhatsApp: {$settings->whatsapp_number}" : null,
            $settings?->messenger_url ? "• Messenger: {$settings->messenger_url}" : null,
        ])->filter()->join("\n");
        $context = [
            '{product_name}' => $product?->name ?? 'this product',
            '{product_description}' => $product?->description ?: 'Please contact the store for more details.',
            '{category_name}' => $product?->category?->name ?? 'Product',
            '{variation_names}' => $variationNames ?: 'Standard',
            '{variation_list}' => $variationList ?: ($product ? "• Standard: {$currency}".number_format($product->price, 2) : ''),
            '{lowest_price}' => $lowestPrice !== null ? number_format((float) $lowestPrice, 2) : 'Contact the store',
            '{currency_symbol}' => $currency,
            '{ordering_instructions}' => $contact?->ordering_instructions ?: 'Send the store owner your selected product and variation for confirmation.',
            '{payment_instructions}' => $settings?->payment_instructions ?: 'Please contact the store owner to confirm the available payment method.',
            '{delivery_instructions}' => $settings?->delivery_instructions ?: 'Please contact the store owner to confirm delivery options for your location.',
            '{store_name}' => $store->name,
            '{contact_list}' => $contactList ?: '• Use “Ask about this product” to send an email inquiry.',
        ];
        if ($intent === 'product_details' && $product) return [$this->renderReply($settings?->product_details_reply ?: $defaults['product_details_reply'], $context), true, $intent];
        if ($intent === 'price' && $product) {
            return [$this->renderReply($settings?->price_reply ?: $defaults['price_reply'], $context), true, $intent];
        }
        if ($intent === 'ordering') return [$this->renderReply($settings?->ordering_reply ?: $defaults['ordering_reply'], $context), true, $intent];
        if ($intent === 'payment') return [$this->renderReply($settings?->payment_reply ?: $defaults['payment_reply'], $context), (bool) $settings?->payment_instructions, $intent];
        if ($intent === 'delivery') return [$this->renderReply($settings?->delivery_reply ?: $defaults['delivery_reply'], $context), (bool) $settings?->delivery_instructions, $intent];
        if ($intent === 'contact') {
            return [$this->renderReply($settings?->contact_reply ?: $defaults['contact_reply'], $context), (bool) $contactList, $intent];
        }
        return [$settings?->fallback_message ?: "I don't have that detail yet. Please send the store owner a product inquiry for a confirmed answer.", false, $intent];
    }

    private function renderReply(string $template, array $context): string
    {
        // Keep existing stores that saved the original Peso-only default dynamic.
        $template = str_replace('₱{lowest_price}', '{currency_symbol}{lowest_price}', $template);
        return trim(strtr($template, $context));
    }

    private function quickReplies(): array
    {
        return [
            ['intent'=>'ordering','label'=>'How to order'], ['intent'=>'payment','label'=>'Payment'],
            ['intent'=>'delivery','label'=>'Delivery'], ['intent'=>'contact','label'=>'Contact the store'],
        ];
    }

    private function handoff(Store $store): array
    {
        return [
            'email' => $store->settings?->contact_email,
            'phone' => $store->settings?->phone,
            'messenger_url' => $store->chatSettings?->messenger_url,
            'whatsapp_number' => $store->chatSettings?->whatsapp_number,
        ];
    }
}
