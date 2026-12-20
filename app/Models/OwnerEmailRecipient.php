<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class OwnerEmailRecipient extends Model {
    protected $fillable=['campaign_id','user_id','store_id','email','status','sent_at','error'];
    protected $casts=['sent_at'=>'datetime'];
    public function campaign(){return $this->belongsTo(OwnerEmailCampaign::class,'campaign_id');}
    public function user(){return $this->belongsTo(User::class);}
    public function store(){return $this->belongsTo(Store::class);}
}
