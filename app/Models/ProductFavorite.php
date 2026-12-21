<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductFavorite extends Model
{
    protected $fillable = ['store_id', 'product_id', 'visitor_hash'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
