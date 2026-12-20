<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StoreFaq extends Model {
    protected $fillable=['store_id','question','answer','keywords','position','active'];
    protected $casts=['active'=>'boolean'];
    public function store(){ return $this->belongsTo(Store::class); }
}
