<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LegalAcceptance extends Model {
    protected $fillable=['user_id','terms_version','privacy_version','source','ip_address','user_agent','accepted_at'];
    protected $casts=['accepted_at'=>'datetime'];
    public function user(){ return $this->belongsTo(User::class); }
}
