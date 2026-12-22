<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StoreAccess;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Optional creative services and setup help (V33).
 *
 * Flow: requested -> quoted -> accepted_awaiting_payment -> payment_submitted
 *       -> paid_ready -> in_progress -> proof_ready -> (revision_requested -> in_progress ->) completed
 *
 * Paid work starts only after the owner accepts a written quote and support
 * verifies the wallet payment. Files are kept on the private `local` disk.
 */
class CreativeServiceController extends Controller
{
    private const TABLE = 'creative_service_requests';
    private const DISK = 'local';
    private const IMAGE_KB = 6144;
    private const VIDEO_KB = 20480;
    private const MAX_FILES = 24;
    private const MAX_BYTES = 80 * 1024 * 1024;
    private const MAX_VIDEOS = 2;
    private const LEGACY_SERVICES = ['photo_editing', 'product_setup', 'catalog_design', 'other'];

    public function __construct(private StoreAccess $access) {}

    /* ------------------------------------------------------------------ owner */

    public function index(Request $request, int $store)
    {
        $owned = $this->access->find($request->user(), $store);
        $methods = DB::table('creative_payment_methods')->get()->keyBy('code');

        return $this->withUnread(DB::table(self::TABLE.' as r')->select('r.*')->where('r.store_id', $owned->id), 'owner')
            ->orderByDesc('r.updated_at')->orderByDesc('r.id')->get()
            ->map(fn ($r) => $this->present($r, $methods))->values();
    }

    public function catalog(Request $request, int $store)
    {
        $this->access->find($request->user(), $store);

        return DB::table('creative_service_rates')->where('active', true)->where('code', '!=', 'minimum')
            ->orderBy('sort_order')->orderBy('label')
            ->get(['code', 'label', 'description', 'unit', 'automation_key', 'auto_quote_enabled'])
            ->map(fn ($r) => [...(array) $r, 'auto_quote_enabled' => (bool) $r->auto_quote_enabled])->values();
    }

    public function estimate(Request $request, int $store)
    {
        $this->access->find($request->user(), $store);
        $data = $request->validate([
            'services' => ['required', 'array', 'min:1', 'max:10'],
            'services.*' => ['string', 'distinct'],
            'item_count' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        return $this->calculate($data['services'], (int) $data['item_count']);
    }

    public function store(Request $request, int $store)
    {
        $owned = $this->access->find($request->user(), $store);
        $data = $request->validate([
            'services' => ['required_without:service', 'array', 'min:1', 'max:10'],
            'services.*' => ['string', 'distinct'],
            'service' => ['required_without:services', 'string', Rule::in(self::LEGACY_SERVICES)],
            'brief' => ['required', 'string', 'min:10', 'max:4000'],
            'item_count' => ['required', 'integer', 'min:1', 'max:1000'],
            'external_processing_consent' => ['sometimes', 'boolean'],
        ]);

        $row = [
            'store_id' => $owned->id,
            'user_id' => $request->user()->id,
            'brief' => $data['brief'],
            'item_count' => $data['item_count'],
            'status' => 'requested',
            'external_processing_consent' => $request->boolean('external_processing_consent'),
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if (! empty($data['services'])) {
            $estimate = $this->calculate($data['services'], (int) $data['item_count']);
            $row += [
                'service' => $data['services'][0],
                'services' => json_encode(array_values($data['services'])),
                'estimate_amount_centavos' => $estimate['total_centavos'],
                'estimate_lines' => json_encode($estimate['lines']),
            ];
        } else {
            $row += ['service' => $data['service'], 'services' => json_encode([$data['service']])];
        }
        $id = DB::table(self::TABLE)->insertGetId($row);

        return response()->json(DB::table(self::TABLE)->find($id), 201);
    }

    /** Free setup guidance tied to a setup-tour step. Never authorizes paid work. */
    public function setupHelp(Request $request, int $store)
    {
        $owned = $this->access->find($request->user(), $store);
        $data = $request->validate([
            'step' => ['required', 'integer', 'between:1,8'],
            'brief' => ['required', 'string', 'min:10', 'max:3500'],
        ]);

        $id = DB::transaction(function () use ($owned, $request, $data) {
            $id = DB::table(self::TABLE)->insertGetId([
                'store_id' => $owned->id,
                'user_id' => $request->user()->id,
                'service' => 'setup_help',
                'services' => json_encode(['setup_help']),
                'setup_step' => $data['step'],
                'brief' => $data['brief'],
                'item_count' => 1,
                'status' => 'requested',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->post($id, 'owner', $data['brief'], $request->user()->id);

            return $id;
        });

        return response()->json(DB::table(self::TABLE)->find($id), 201);
    }

    public function accept(Request $request, int $store, int $serviceRequest)
    {
        $seen = $request->validate([
            'quote_acceptance' => ['accepted'],
            'quote_amount_centavos' => ['sometimes', 'integer'],
            'quoted_at' => ['sometimes', 'nullable', 'string', 'max:40'],
        ]);
        $item = $this->ownedRequest($request, $store, $serviceRequest);
        abort_unless($item->status === 'quoted' && $item->quote_amount_centavos !== null && $item->quote_scope, 409, 'A complete written quote is required before acceptance.');
        // The owner agrees only to the quote on their screen, never to one support changed meanwhile.
        $changed = 'Support updated this quote. Review the new price and terms before accepting.';
        abort_if(isset($seen['quote_amount_centavos']) && (int) $seen['quote_amount_centavos'] !== (int) $item->quote_amount_centavos, 409, $changed);
        abort_if(isset($seen['quoted_at']) && $seen['quoted_at'] !== (string) $item->quoted_at, 409, $changed);
        $accepted = DB::table(self::TABLE)->where('id', $item->id)->where('status', 'quoted')
            ->where('quote_amount_centavos', $item->quote_amount_centavos)->where('quoted_at', $item->quoted_at)
            ->update(['status' => 'accepted_awaiting_payment', 'accepted_at' => now(), 'updated_at' => now()]);
        abort_unless($accepted, 409, $changed);

        return DB::table(self::TABLE)->find($item->id);
    }

    /** Instant written quote for standard photo work, from the admin's current rates. */
    public function automaticQuote(Request $request, int $store, int $serviceRequest)
    {
        $item = $this->ownedRequest($request, $store, $serviceRequest);
        abort_unless($item->status === 'requested', 409, 'This request already has a quote.');
        abort_unless($item->external_processing_consent, 422, 'Instant quotes need your consent to image processing. Support will quote this request instead.');
        abort_if($item->item_count > 12, 422, 'Instant quotes cover up to 12 images. Support will quote larger requests.');
        $codes = json_decode((string) $item->services, true) ?: [];
        $rates = DB::table('creative_service_rates')->whereIn('code', $codes)->where('active', true)->get();
        abort_unless($codes && $rates->count() === count($codes) && $rates->every(fn ($r) => $r->auto_quote_enabled && $r->automation_key && $r->auto_quote_scope), 422, 'One of the selected services needs a support quote.');
        $sources = DB::table('creative_service_files')->where('creative_service_request_id', $item->id)->where('kind', 'source')->get();
        abort_unless($sources->count() === (int) $item->item_count && $sources->every(fn ($f) => str_starts_with($f->mime, 'image/')), 422, "Upload exactly {$item->item_count} product photo(s) before requesting an instant quote.");
        $method = $this->readyPaymentMethod();
        abort_unless($method, 409, 'Instant quotes are paused until a payment QR is configured. Support will send your quote.');

        $estimate = $this->calculate($codes, (int) $item->item_count);
        $scope = $rates->sortBy('sort_order')->map(fn ($r) => "{$r->label}: {$r->auto_quote_scope}")->implode("\n")
            ."\n{$item->item_count} image(s). Private previews for approval. Work begins after the wallet payment is verified.";
        DB::transaction(function () use ($item, $estimate, $rates, $scope, $method) {
            DB::table(self::TABLE)->where('id', $item->id)->update([
                'status' => 'quoted',
                'quote_scope' => $scope,
                'quote_amount_centavos' => $estimate['total_centavos'],
                'included_revisions' => (int) $rates->min('auto_quote_revisions'),
                'estimated_delivery' => now()->addDays((int) $rates->max('auto_quote_days'))->toDateString(),
                'payment_method' => $method->code,
                'quoted_at' => now(),
                'updated_at' => now(),
            ]);
            $this->post($item->id, 'system', 'Instant written quote: ₱'.number_format($estimate['total_centavos'] / 100, 2).'. Review it under Quote & payment.');
        });

        return DB::table(self::TABLE)->find($item->id);
    }

    public function submitPayment(Request $request, int $store, int $serviceRequest)
    {
        $data = $request->validate(['payment_reference' => ['required', 'string', 'min:4', 'max:80', 'regex:/^[A-Za-z0-9 \-]+$/']]);
        $item = $this->ownedRequest($request, $store, $serviceRequest);
        abort_unless(in_array($item->status, ['accepted_awaiting_payment', 'payment_submitted'], true), 409, 'Accept the written quote before sending payment details.');
        DB::table(self::TABLE)->where('id', $item->id)->update([
            'status' => 'payment_submitted',
            'payment_reference' => trim($data['payment_reference']),
            'payment_submitted_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table(self::TABLE)->find($item->id);
    }

    public function paymentQr(Request $request, int $store, int $serviceRequest)
    {
        $item = $this->ownedRequest($request, $store, $serviceRequest);
        abort_unless($item->accepted_at && $item->payment_method, 404, 'Payment QR unavailable.');
        $method = DB::table('creative_payment_methods')->where('code', $item->payment_method)->where('active', true)->first();
        abort_unless($method && $method->qr_path && Storage::disk(self::DISK)->exists($method->qr_path), 404, 'Payment QR unavailable.');

        return Storage::disk(self::DISK)->response($method->qr_path, $method->code.'-qr.'.pathinfo($method->qr_path, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store']);
    }

    public function thread(Request $request, int $store, int $serviceRequest)
    {
        return $this->threadFor($this->ownedRequest($request, $store, $serviceRequest), 'owner', $request->query('view') !== 'files');
    }

    public function message(Request $request, int $store, int $serviceRequest)
    {
        return $this->addMessage($request, $this->ownedRequest($request, $store, $serviceRequest), 'owner');
    }

    public function file(Request $request, int $store, int $serviceRequest)
    {
        $item = $this->ownedRequest($request, $store, $serviceRequest);
        $kind = $request->validate(['kind' => ['required', Rule::in(['source', 'receipt'])]])['kind'];
        abort_unless(
            ($kind === 'source' && $item->status === 'requested')
            || ($kind === 'receipt' && in_array($item->status, ['accepted_awaiting_payment', 'payment_submitted'], true)),
            409,
            $kind === 'source' ? 'Originals can be added before the quote. Message support for later changes.' : 'Receipts can be attached after accepting the quote.'
        );

        return $this->storeFile($request, $item, $kind);
    }

    public function download(Request $request, int $store, int $serviceRequest, int $file)
    {
        return $this->streamFile($this->ownedRequest($request, $store, $serviceRequest), $file);
    }

    public function removeFile(Request $request, int $store, int $serviceRequest, int $file)
    {
        $item = $this->ownedRequest($request, $store, $serviceRequest);
        $row = $this->fileRow($item, $file);
        abort_unless(
            ($row->kind === 'source' && in_array($item->status, ['requested', 'completed'], true))
            || ($row->kind === 'final' && $item->status === 'completed'),
            409,
            'This file is part of active work. Ask support in the conversation to change it.'
        );

        return $this->deleteFile($item, $row);
    }

    public function ownerStatus(Request $request, int $store, int $serviceRequest)
    {
        $item = $this->ownedRequest($request, $store, $serviceRequest);
        $data = $request->validate([
            'status' => ['required', Rule::in(['completed', 'revision_requested'])],
            'revision_action' => ['required_if:status,revision_requested', 'nullable', Rule::in(['reframe', 'background', 'color_review', 'other'])],
            'revision_note' => ['required_if:status,revision_requested', 'nullable', 'string', 'min:10', 'max:2000'],
        ]);
        abort_unless($item->status === 'proof_ready', 409, 'Approve or request changes once a preview is ready.');

        if ($data['status'] === 'completed') {
            DB::table(self::TABLE)->where('id', $item->id)->update(['status' => 'completed', 'completed_at' => now(), 'updated_at' => now()]);
            $this->post($item->id, 'system', 'The owner approved the delivery. Request completed.');
        } else {
            abort_unless((int) $item->revision_count < (int) $item->included_revisions, 409, 'All included revisions are used. Ask support for a new quote for further changes.');
            DB::transaction(function () use ($item, $data, $request) {
                DB::table(self::TABLE)->where('id', $item->id)->update([
                    'status' => 'revision_requested',
                    'revision_count' => (int) $item->revision_count + 1,
                    'revision_action' => $data['revision_action'],
                    'revision_note' => $data['revision_note'],
                    'updated_at' => now(),
                ]);
                $this->post($item->id, 'owner', "Revision requested ({$data['revision_action']}): {$data['revision_note']}", $request->user()->id);
            });
        }

        return DB::table(self::TABLE)->find($item->id);
    }

    /* ------------------------------------------------------------ superadmin */

    public function adminIndex(Request $request)
    {
        $data = $request->validate([
            'filter' => ['nullable', Rule::in(['needs_action', 'payments', 'new', 'replies', 'open', 'completed', 'all'])],
            'search' => ['nullable', 'string', 'max:80'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = DB::table(self::TABLE.' as r')->join('stores as s', 's.id', '=', 'r.store_id')->select('r.*', 's.name as store_name');
        $this->withUnread($query, 'support');

        match ($data['filter'] ?? 'all') {
            'needs_action' => $query->where(fn ($q) => $q->whereIn('r.status', ['requested', 'payment_submitted', 'revision_requested'])->orWhereExists($this->unreadExists('support'))),
            'payments' => $query->where('r.status', 'payment_submitted'),
            'new' => $query->where('r.status', 'requested'),
            'replies' => $query->whereExists($this->unreadExists('support')),
            'open' => $query->where('r.status', '!=', 'completed'),
            'completed' => $query->where('r.status', 'completed'),
            default => null,
        };
        if (! empty($data['search'])) {
            $term = trim(ltrim($data['search'], '#'));
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
            $query->where(function ($q) use ($term, $like) {
                $q->whereRaw("s.name LIKE ? ESCAPE '!'", [$like]);
                if (ctype_digit($term)) {
                    $q->orWhere('r.id', (int) $term);
                }
            });
        }
        $page = $query->orderByDesc('r.updated_at')->orderByDesc('r.id')->paginate(20);
        $methods = DB::table('creative_payment_methods')->get()->keyBy('code');

        return [
            'data' => $page->getCollection()->map(fn ($r) => $this->present($r, $methods))->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
        ];
    }

    public function adminSummary()
    {
        $count = fn (array $statuses) => DB::table(self::TABLE)->whereIn('status', $statuses)->count();
        $unread = DB::table(self::TABLE.' as r')->whereExists($this->unreadExists('support'))->count();
        $needs = DB::table(self::TABLE.' as r')->where(fn ($q) => $q->whereIn('r.status', ['requested', 'payment_submitted', 'revision_requested'])->orWhereExists($this->unreadExists('support')))->count();

        return [
            'needs_action' => $needs,
            'unread_replies' => $unread,
            'new_requests' => $count(['requested']),
            'payments' => $count(['payment_submitted']),
            'revision_requests' => $count(['revision_requested']),
            'recent' => DB::table(self::TABLE.' as r')->join('stores as s', 's.id', '=', 'r.store_id')
                ->orderByDesc('r.updated_at')->limit(5)->get(['r.id', 'r.status', 's.name as store_name', 'r.updated_at']),
        ];
    }

    public function quote(Request $request, int $serviceRequest)
    {
        $data = $request->validate([
            'quote_scope' => ['required', 'string', 'min:20', 'max:6000'],
            'quote_amount_centavos' => ['required', 'integer', 'min:1'],
            'included_revisions' => ['required', 'integer', 'min:0', 'max:20'],
            'estimated_delivery' => ['required', 'date', 'after_or_equal:today'],
            'payment_method' => ['nullable', 'string', Rule::in(['gcash', 'maya'])],
        ]);
        $item = $this->findRequest($serviceRequest);
        abort_unless(in_array($item->status, ['requested', 'quoted'], true), 409, 'This request has already been accepted.');
        if (! empty($data['payment_method'])) {
            $method = DB::table('creative_payment_methods')->where('code', $data['payment_method'])->where('active', true)->whereNotNull('qr_path')->first();
            if (! $method) {
                throw ValidationException::withMessages(['payment_method' => ['Enable this payment QR before sending a quote.']]);
            }
        }
        DB::table(self::TABLE)->where('id', $serviceRequest)->update([...$data, 'status' => 'quoted', 'quoted_at' => now(), 'updated_at' => now()]);
        $this->post($serviceRequest, 'system', 'Support sent a written quote: ₱'.number_format($data['quote_amount_centavos'] / 100, 2).'. Review it under Quote & payment.');

        return DB::table(self::TABLE)->find($serviceRequest);
    }

    public function confirmPayment(Request $request, int $serviceRequest)
    {
        $item = $this->findRequest($serviceRequest);
        abort_unless(in_array($item->status, ['accepted_awaiting_payment', 'payment_submitted'], true), 409, 'The owner must accept the quote first.');
        DB::table(self::TABLE)->where('id', $serviceRequest)->update(['status' => 'paid_ready', 'payment_confirmed_at' => now(), 'updated_at' => now()]);
        $this->post($serviceRequest, 'system', 'Payment verified. Work can begin.');

        return DB::table(self::TABLE)->find($serviceRequest);
    }

    public function status(Request $request, int $serviceRequest)
    {
        $data = $request->validate(['status' => ['required', Rule::in(['in_progress', 'proof_ready'])]]);
        $item = $this->findRequest($serviceRequest);
        $allowed = ['in_progress' => ['paid_ready', 'revision_requested'], 'proof_ready' => ['in_progress']];
        abort_unless(in_array($item->status, $allowed[$data['status']], true), 409, "A request that is {$item->status} cannot move to {$data['status']}.");
        if ($data['status'] === 'proof_ready') {
            abort_unless(DB::table('creative_service_files')->where('creative_service_request_id', $item->id)->whereIn('kind', ['proof', 'final'])->exists(), 422, 'Attach a preview before sending it for review.');
        }
        DB::table(self::TABLE)->where('id', $serviceRequest)->update(['status' => $data['status'], 'updated_at' => now()]);
        if ($data['status'] === 'proof_ready') {
            $this->post($serviceRequest, 'system', 'A preview is ready. Approve it or request a revision.');
        }

        return DB::table(self::TABLE)->find($serviceRequest);
    }

    public function completeSetupHelp(int $serviceRequest)
    {
        $item = $this->findRequest($serviceRequest);
        abort_unless($item->setup_step !== null, 422, 'Only setup guidance requests can be closed without a charge.');
        abort_unless($item->status === 'requested', 409, 'This setup request is already closed.');
        DB::table(self::TABLE)->where('id', $serviceRequest)->update(['status' => 'completed', 'completed_at' => now(), 'updated_at' => now()]);
        $this->post($serviceRequest, 'system', 'Setup guidance closed. No charge.');

        return DB::table(self::TABLE)->find($serviceRequest);
    }

    public function adminThread(Request $request, int $serviceRequest)
    {
        return $this->threadFor($this->findRequest($serviceRequest), 'support', $request->query('view') !== 'files');
    }

    public function adminMessage(Request $request, int $serviceRequest)
    {
        return $this->addMessage($request, $this->findRequest($serviceRequest), 'support');
    }

    public function adminFile(Request $request, int $serviceRequest)
    {
        $item = $this->findRequest($serviceRequest);
        $kind = $request->validate(['kind' => ['required', Rule::in(['proof', 'final'])]])['kind'];
        abort_unless(in_array($item->status, ['paid_ready', 'in_progress', 'revision_requested', 'proof_ready'], true), 409, 'Verify payment before attaching previews or final work.');

        return $this->storeFile($request, $item, $kind);
    }

    public function adminDownload(int $serviceRequest, int $file)
    {
        return $this->streamFile($this->findRequest($serviceRequest), $file);
    }

    public function adminRemoveFile(int $serviceRequest, int $file)
    {
        $item = $this->findRequest($serviceRequest);
        $row = $this->fileRow($item, $file);
        abort_if($row->kind === 'receipt', 409, 'Payment receipts stay with the payment record.');

        return $this->deleteFile($item, $row);
    }

    public function rates()
    {
        return DB::table('creative_service_rates')->orderBy('sort_order')->orderBy('label')->get()->map(fn ($r) => [
            'code' => $r->code, 'label' => $r->label, 'description' => $r->description, 'unit' => $r->unit,
            'automation_key' => $r->automation_key, 'auto_quote_enabled' => (bool) $r->auto_quote_enabled,
            'auto_quote_scope' => $r->auto_quote_scope, 'auto_quote_days' => (int) $r->auto_quote_days,
            'auto_quote_revisions' => (int) $r->auto_quote_revisions, 'sort_order' => (int) $r->sort_order,
            'price_centavos' => (int) $r->price_centavos, 'active' => (bool) $r->active,
        ])->values();
    }

    public function saveRate(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'regex:/^[a-z][a-z0-9_]{2,39}$/', Rule::notIn(['setup_help'])],
            'label' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'price_centavos' => ['required', 'integer', 'min:0', 'max:100000000'],
            'unit' => ['required', Rule::in(['per_item', 'per_request'])],
            'automation_key' => ['nullable', Rule::in(['photo_cleanup', 'background_removal'])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'active' => ['required', 'boolean'],
            'auto_quote_enabled' => ['required', 'boolean'],
            'auto_quote_scope' => ['nullable', 'string', 'max:500'],
            'auto_quote_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'auto_quote_revisions' => ['nullable', 'integer', 'min:0', 'max:5'],
        ]);
        if ($data['code'] === 'minimum') {
            $data['automation_key'] = null;
            $data['auto_quote_enabled'] = false;
        }
        if ($data['auto_quote_enabled'] && (! $data['active'] || empty($data['automation_key']) || blank($data['auto_quote_scope'] ?? null))) {
            throw ValidationException::withMessages(['auto_quote_enabled' => ['Instant quotes need an active service, an automation type and a standard quote scope.']]);
        }
        if ($data['price_centavos'] < 1 && $data['code'] !== 'minimum') {
            throw ValidationException::withMessages(['price_centavos' => ['Enter a price above zero.']]);
        }
        $exists = DB::table('creative_service_rates')->where('code', $data['code'])->exists();
        DB::table('creative_service_rates')->updateOrInsert(['code' => $data['code']], [
            ...$data,
            'description' => ($data['description'] ?? null) ?: null,
            'auto_quote_scope' => ($data['auto_quote_scope'] ?? null) ?: null,
            'sort_order' => $data['sort_order'] ?? 100,
            'auto_quote_days' => $data['auto_quote_days'] ?? 3,
            'auto_quote_revisions' => $data['auto_quote_revisions'] ?? 1,
            'updated_at' => now(),
        ] + ($exists ? [] : ['created_at' => now()]));

        return response()->json(DB::table('creative_service_rates')->where('code', $data['code'])->first(), $exists ? 200 : 201);
    }

    public function archiveRate(string $code)
    {
        abort_if($code === 'minimum', 422, 'The minimum order rate cannot be archived. Set it to 0 instead.');
        $updated = DB::table('creative_service_rates')->where('code', $code)->update(['active' => false, 'auto_quote_enabled' => false, 'updated_at' => now()]);
        abort_unless($updated, 404);

        return response()->noContent();
    }

    public function automationReadiness()
    {
        return [
            'photoroom_configured' => filled(config('services.photoroom.key')),
            'payment_qr_ready' => (bool) $this->readyPaymentMethod(),
            'queue' => 'creative',
        ];
    }

    public function paymentMethods()
    {
        return DB::table('creative_payment_methods')->orderBy('code')->get()->map(fn ($m) => [
            'code' => $m->code,
            'recipient_name' => $m->recipient_name,
            'active' => (bool) $m->active,
            'qr_available' => (bool) ($m->qr_path && Storage::disk(self::DISK)->exists($m->qr_path)),
        ])->values();
    }

    public function savePaymentMethod(Request $request, string $code)
    {
        abort_unless(in_array($code, ['gcash', 'maya'], true), 404);
        $data = $request->validate([
            'recipient_name' => ['required', 'string', 'max:120'],
            'qr' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
        ]);
        $method = DB::table('creative_payment_methods')->where('code', $code)->first();
        $path = $method?->qr_path;
        if ($request->hasFile('qr')) {
            $new = $request->file('qr')->storeAs('creative-payment', $code.'-'.Str::random(8).'.'.$request->file('qr')->extension(), self::DISK);
            if ($path) {
                Storage::disk(self::DISK)->delete($path);
            }
            $path = $new;
        }
        $active = $request->boolean('active');
        if ($active && ! $path) {
            throw ValidationException::withMessages(['qr' => ['Upload the QR image before enabling this payment method.']]);
        }
        DB::table('creative_payment_methods')->updateOrInsert(['code' => $code], [
            'recipient_name' => trim($data['recipient_name']),
            'qr_path' => $path,
            'active' => $active,
            'updated_at' => now(),
        ] + ($method ? [] : ['created_at' => now()]));

        return collect($this->paymentMethods())->firstWhere('code', $code);
    }

    /* --------------------------------------------------------------- helpers */

    /** @return array{total_centavos:int,requires_support_review:bool,lines:array} */
    private function calculate(array $codes, int $count): array
    {
        $codes = array_values(array_unique($codes));
        $rates = DB::table('creative_service_rates')->where('active', true)->where('code', '!=', 'minimum')->whereIn('code', $codes)->get()->keyBy('code');
        $unknown = array_diff($codes, $rates->keys()->all());
        if ($unknown) {
            throw ValidationException::withMessages(['services' => ['These services are not available: '.implode(', ', $unknown).'.']]);
        }
        $lines = [];
        foreach ($rates->sortBy('sort_order') as $rate) {
            $quantity = $rate->unit === 'per_item' ? $count : 1;
            $lines[] = ['code' => $rate->code, 'label' => $rate->label, 'quantity' => $quantity, 'amount_centavos' => (int) $rate->price_centavos * $quantity];
        }
        $total = array_sum(array_column($lines, 'amount_centavos'));
        $minimum = DB::table('creative_service_rates')->where('code', 'minimum')->where('active', true)->value('price_centavos');
        if ($minimum && $total < $minimum) {
            $lines[] = ['code' => 'minimum_adjustment', 'label' => 'Minimum order adjustment', 'quantity' => 1, 'amount_centavos' => $minimum - $total];
            $total = (int) $minimum;
        }

        return [
            'total_centavos' => $total,
            'requires_support_review' => $count > 12 || $rates->contains(fn ($r) => ! $r->auto_quote_enabled || ! $r->automation_key),
            'lines' => $lines,
        ];
    }

    private function ownedRequest(Request $request, int $store, int $id): object
    {
        $owned = $this->access->find($request->user(), $store);
        $item = DB::table(self::TABLE)->where('store_id', $owned->id)->where('id', $id)->first();
        abort_unless($item, 404);

        return $item;
    }

    private function findRequest(int $id): object
    {
        $item = DB::table(self::TABLE)->find($id);
        abort_unless($item, 404);

        return $item;
    }

    private function readyPaymentMethod(): ?object
    {
        return DB::table('creative_payment_methods')->where('active', true)->whereNotNull('qr_path')->orderBy('code')->get()
            ->first(fn ($m) => Storage::disk(self::DISK)->exists($m->qr_path));
    }

    private function present(object $r, $methods): array
    {
        $row = (array) $r;
        $method = $r->payment_method ? $methods->get($r->payment_method) : null;
        $row['unread_message_count'] = (int) ($r->unread_message_count ?? 0);
        $row['has_unread'] = $row['unread_message_count'] > 0;
        $row['external_processing_consent'] = (bool) ($r->external_processing_consent ?? false);
        $row['payment_recipient'] = $method?->recipient_name;
        $row['payment_qr_available'] = (bool) ($method && $method->active && $method->qr_path);
        unset($row['owner_read_message_id'], $row['support_read_message_id']);

        return $row;
    }

    /** Messages written by the other side after the viewer last opened the thread. */
    private function unreadQuery(string $viewer)
    {
        $roles = $viewer === 'owner' ? ['support', 'system'] : ['owner'];
        $read = $viewer === 'owner' ? 'r.owner_read_message_id' : 'r.support_read_message_id';

        return DB::table('creative_service_messages as m')
            ->whereColumn('m.creative_service_request_id', 'r.id')
            ->whereIn('m.role', $roles)
            ->whereRaw("m.id > COALESCE($read, 0)");
    }

    private function unreadExists(string $viewer)
    {
        return $this->unreadQuery($viewer)->select(DB::raw(1));
    }

    private function withUnread($query, string $viewer)
    {
        return $query->selectSub($this->unreadQuery($viewer)->selectRaw('count(*)'), 'unread_message_count');
    }

    private function threadFor(object $item, string $viewer, bool $markRead = true): array
    {
        if ($markRead) { // the Files tab does not show messages, so it must not mark them as read
            $last = (int) DB::table('creative_service_messages')->where('creative_service_request_id', $item->id)->max('id');
            DB::table(self::TABLE)->where('id', $item->id)->update([$viewer === 'owner' ? 'owner_read_message_id' : 'support_read_message_id' => $last]);
        }

        return [
            'messages' => DB::table('creative_service_messages')->where('creative_service_request_id', $item->id)
                ->orderBy('created_at')->orderBy('id')->get(['id', 'role', 'body', 'created_at']),
            'files' => DB::table('creative_service_files')->where('creative_service_request_id', $item->id)
                ->orderBy('id')->get(['id', 'kind', 'original_name', 'mime', 'size']),
        ];
    }

    private function addMessage(Request $request, object $item, string $role)
    {
        $body = $request->validate(['body' => ['required', 'string', 'max:2000']])['body'];
        abort_if(trim($body) === '', 422, 'Write a message first.');
        $id = $this->post($item->id, $role, trim($body), $request->user()->id);

        return response()->json(DB::table('creative_service_messages')->find($id, ['id', 'role', 'body', 'created_at']), 201);
    }

    private function post(int $requestId, string $role, string $body, ?int $userId = null): int
    {
        $now = now();
        $id = DB::table('creative_service_messages')->insertGetId([
            'creative_service_request_id' => $requestId, 'user_id' => $userId, 'role' => $role, 'body' => $body,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $read = match ($role) { 'owner' => ['owner_read_message_id' => $id], 'support' => ['support_read_message_id' => $id], default => [] };
        DB::table(self::TABLE)->where('id', $requestId)->update(['updated_at' => $now] + $read); // the author has read their own message

        return $id;
    }

    private function storeFile(Request $request, object $item, string $kind)
    {
        $request->validate(['file' => ['required', 'file']]);
        /** @var UploadedFile $upload */
        $upload = $request->file('file');
        $mime = (string) $upload->getMimeType();
        $isVideo = str_starts_with($mime, 'video/');
        if ($isVideo) {
            $request->validate(['file' => ['mimetypes:video/mp4,video/webm,video/quicktime', 'max:'.self::VIDEO_KB]]);
            abort_if($kind === 'receipt', 422, 'Receipts must be photos.');
        } else {
            $request->validate(['file' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::IMAGE_KB, 'dimensions:min_width=1,min_height=1']]);
        }

        $existing = DB::table('creative_service_files')->where('creative_service_request_id', $item->id);
        abort_if((clone $existing)->count() >= self::MAX_FILES, 422, 'This request already has '.self::MAX_FILES.' files. Remove one first.');
        abort_if((clone $existing)->sum('size') + $upload->getSize() > self::MAX_BYTES, 422, 'This request has reached its 80 MB file limit.');
        abort_if($isVideo && (clone $existing)->where('mime', 'like', 'video/%')->count() >= self::MAX_VIDEOS, 422, 'Each request can include two video clips.');

        [$width, $height] = $isVideo ? [null, null] : (@getimagesize($upload->getRealPath()) ?: [null, null]);
        $path = $upload->storeAs("creative/{$item->id}", Str::uuid().'.'.$upload->extension(), self::DISK);
        $name = Str::limit(preg_replace('/[^\w.\- ]+/u', '_', $upload->getClientOriginalName()) ?: 'file', 180, '');
        $id = DB::table('creative_service_files')->insertGetId([
            'creative_service_request_id' => $item->id, 'user_id' => $request->user()->id, 'kind' => $kind,
            'path' => $path, 'original_name' => $name, 'mime' => $mime, 'size' => $upload->getSize(),
            'width' => $width, 'height' => $height, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($kind === 'source') {
            $this->refreshAssessment($item->id);
        }
        DB::table(self::TABLE)->where('id', $item->id)->update(['updated_at' => now()]);

        return response()->json(DB::table('creative_service_files')->find($id, ['id', 'kind', 'original_name', 'mime', 'size']), 201);
    }

    /** Simple checks shown to owner and support next to the source files. */
    private function refreshAssessment(int $requestId): void
    {
        $files = DB::table('creative_service_files')->where('creative_service_request_id', $requestId)->where('kind', 'source')->orderBy('id')->get()
            ->map(function ($f) {
                $tips = [];
                if (str_starts_with($f->mime, 'video/')) {
                    $tips[] = 'Video clip: support will review it for the quote.';
                } elseif (! $f->width || ! $f->height) {
                    $tips[] = 'Size could not be read; support will check this file.';
                } else {
                    if (min($f->width, $f->height) < 1000) {
                        $tips[] = 'Low resolution: a larger original gives a sharper result.';
                    }
                    if (abs($f->width / $f->height - 1) > 0.25) {
                        $tips[] = 'Will be framed to a square catalog image; keep space around the product.';
                    }
                    if (! $tips) {
                        $tips[] = 'Good size for catalog use.';
                    }
                }

                return ['file_id' => $f->id, 'name' => $f->original_name, 'width' => $f->width, 'height' => $f->height, 'suggestions' => $tips];
            })->values();
        DB::table(self::TABLE)->where('id', $requestId)->update(['assessment' => $files->isEmpty() ? null : json_encode(['files' => $files])]);
    }

    private function fileRow(object $item, int $file): object
    {
        $row = DB::table('creative_service_files')->where('creative_service_request_id', $item->id)->where('id', $file)->first();
        abort_unless($row, 404);

        return $row;
    }

    private function streamFile(object $item, int $file)
    {
        $row = $this->fileRow($item, $file);
        abort_unless(Storage::disk(self::DISK)->exists($row->path), 404, 'This file is no longer stored.');

        return Storage::disk(self::DISK)->download($row->path, $row->original_name, ['Content-Type' => $row->mime, 'Cache-Control' => 'private, no-store']);
    }

    private function deleteFile(object $item, object $row)
    {
        Storage::disk(self::DISK)->delete($row->path);
        DB::table('creative_service_files')->where('id', $row->id)->delete();
        if ($row->kind === 'source') {
            $this->refreshAssessment($item->id);
        }

        return response()->noContent();
    }
}
