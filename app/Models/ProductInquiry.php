<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductInquiry extends Model
{
    protected $fillable = [
        'store_id', 'product_id', 'product_name_snapshot', 'variation_name',
        'price', 'currency_symbol', 'customer_name', 'customer_email',
        'message', 'status', 'sent_at', 'privacy_acknowledged_at',
    ];

    protected $casts = ['price' => 'decimal:2', 'sent_at' => 'datetime', 'privacy_acknowledged_at' => 'datetime'];

    public function store() { return $this->belongsTo(Store::class); }
    public function product() { return $this->belongsTo(Product::class); }
}
