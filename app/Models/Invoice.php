<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Invoice extends Model {
    protected $guarded=[];
    protected $casts=['paid_at'=>'datetime','period_starts_at'=>'datetime','period_ends_at'=>'datetime'];
    public function store(){return $this->belongsTo(Store::class);}
    public function paymentOrder(){return $this->belongsTo(PaymentOrder::class);}
}
