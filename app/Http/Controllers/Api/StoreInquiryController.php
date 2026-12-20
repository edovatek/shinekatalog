<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\ProductInquiryMail;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class StoreInquiryController extends Controller
{
    public function store(Request $request, string $slug)
    {
        $store = Store::where('slug', $slug)->where('status', 'published')
            ->with('settings')->firstOrFail();
        abort_unless($store->settings?->contact_email, 422, 'This store is still setting up its inquiry email.');

        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'variation_id' => ['nullable', 'integer'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_email' => ['required', 'email:rfc', 'max:255'],
            'message' => ['required', 'string', 'max:2000'],
            'privacy_acknowledged' => ['accepted'],
        ]);
        $product = $store->products()->whereKey($data['product_id'])
            ->where('is_active', true)->where('plan_locked', false)->firstOrFail();
        $variation = ! empty($data['variation_id'])
            ? $product->variations()->whereKey($data['variation_id'])->firstOrFail()
            : $product->variations()->first();
        $price = $variation?->price ?? $product->price;
        $currency = $store->settings->currency_symbol ?: '₱';

        $inquiry = $store->productInquiries()->create([
            'product_id' => $product->id,
            'product_name_snapshot' => $product->name,
            'variation_name' => $variation?->name ?: 'Standard',
            'price' => $price,
            'currency_symbol' => $currency,
            'customer_name' => $data['customer_name'],
            'customer_email' => $data['customer_email'],
            'message' => $data['message'],
            'status' => 'pending',
            'privacy_acknowledged_at' => now(),
        ]);

        try {
            Mail::to($store->settings->contact_email)->send(new ProductInquiryMail([
                'store_name' => $store->name,
                'product_name' => $product->name,
                'variation_name' => $variation?->name ?: 'Standard',
                'price' => $price,
                'currency_symbol' => $currency,
                'customer_name' => $data['customer_name'],
                'customer_email' => $data['customer_email'],
                'message' => $data['message'],
            ]));
            $inquiry->update(['status' => 'sent', 'sent_at' => now()]);
        } catch (\Throwable $exception) {
            $inquiry->update(['status' => 'failed']);
            report($exception);
            return response()->json(['message' => 'We could not send the inquiry right now. Please try again shortly.'], 502);
        }

        return response()->json(['message' => 'Your inquiry was sent to the store owner.'], 202);
    }
}
