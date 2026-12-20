<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ChatSetting extends Model {
    protected $fillable=['store_id','enabled','greeting','fallback_message','payment_instructions','delivery_instructions','messenger_url','whatsapp_number','history_days','product_details_reply','price_reply','ordering_reply','payment_reply','delivery_reply','contact_reply'];
    protected $casts=['enabled'=>'boolean'];
    public function store(){ return $this->belongsTo(Store::class); }

    protected static function booted(): void
    {
        static::creating(function (ChatSetting $settings) {
            foreach (self::replyDefaults() as $key => $value) {
                if (! $settings->getAttribute($key)) $settings->setAttribute($key, $value);
            }
        });
    }

    public static function replyDefaults(): array
    {
        return [
            'product_details_reply' => "Here are the details for {product_name}:\n\n• Description: {product_description}\n• Category: {category_name}\n• Available options: {variation_names}\n• Starting price: {currency_symbol}{lowest_price}\n\nSelect an option to view its price and photos.",
            'price_reply' => "Choose your preferred option:\n\n{variation_list}\n\nThe product image and price update when you select a variation.",
            'ordering_reply' => "Ordering is easy:\n\n1. Choose a product.\n2. Select your preferred variation.\n3. Click “Ask about this product.”\n4. Enter your name, email, and order message.\n5. Wait for the store owner to confirm availability, payment, and delivery.\n\n{ordering_instructions}",
            'payment_reply' => "Available payment options:\n\n{payment_instructions}\n\nPlease wait for the store owner to confirm your order before sending money. Never share your password, PIN, or OTP.",
            'delivery_reply' => "Delivery information:\n\n{delivery_instructions}\n\nDelivery fees and arrival times may depend on your location and selected product. Send your city or delivery address to the store owner for confirmation.",
            'contact_reply' => "You can contact {store_name} through:\n\n{contact_list}\n\nPlease include the product name and preferred variation so the store owner can assist you faster.",
        ];
    }
}
