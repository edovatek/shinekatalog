<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StoreBackup extends Model {
    protected $fillable = ['store_id','created_by','disk','path','checksum','size_bytes','schema_version','status','expires_at'];
    protected $casts = ['expires_at'=>'datetime'];
    public function store(){ return $this->belongsTo(Store::class); }
}
