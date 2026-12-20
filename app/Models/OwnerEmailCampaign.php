<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class OwnerEmailCampaign extends Model {
    protected $fillable=['created_by','subject','body','recipient_count','status'];
    public function recipients(){return $this->hasMany(OwnerEmailRecipient::class,'campaign_id');}
}
