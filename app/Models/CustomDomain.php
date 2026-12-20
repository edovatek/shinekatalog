<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CustomDomain extends Model {
    protected $fillable=['store_id','hostname','verification_token','status','verified_at','ownership_confirmed_at','ownership_confirmed_by'];
    protected $casts=['verified_at'=>'datetime','ownership_confirmed_at'=>'datetime'];
    protected $hidden=['verification_token'];
    public function store(){ return $this->belongsTo(Store::class); }
}
