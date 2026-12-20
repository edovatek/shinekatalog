<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Subscription extends Model {
    protected $fillable = ['store_id','provider','provider_reference','status','renews_at','expired_at','plan','checkout_reference','last_webhook_id','billing_anchor_day'];
    protected $casts = ['renews_at'=>'datetime','expired_at'=>'datetime','billing_anchor_day'=>'integer'];
    public function store(){ return $this->belongsTo(Store::class); }
}
