<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductReview extends Model
{
    protected $fillable = ['store_id','product_id','customer_name','customer_email','email_hash','rating','comment','status','verification_token_hash','email_verified_at','owner_reply','owner_replied_at','published_at','browser_hash'];
    protected $hidden = ['customer_email','email_hash','verification_token_hash','browser_hash'];
    protected $casts = ['customer_email'=>'encrypted','rating'=>'integer','email_verified_at'=>'datetime','owner_replied_at'=>'datetime','published_at'=>'datetime'];

    public function store(){return $this->belongsTo(Store::class);}
    public function product(){return $this->belongsTo(Product::class);}
}
