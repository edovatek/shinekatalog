<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PaymentOrder extends Model {
    protected $guarded=[];
    protected $casts=['paid_at'=>'datetime','submitted_at'=>'datetime','received_at'=>'datetime','verified_at'=>'datetime','expires_at'=>'datetime','prices_include_tax'=>'boolean'];
    public function store(){return $this->belongsTo(Store::class);}
    public function promotion(){return $this->belongsTo(Promotion::class);}
    public function invoice(){return $this->hasOne(Invoice::class);}
}
