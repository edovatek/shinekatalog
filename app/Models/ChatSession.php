<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class ChatSession extends Model {
    use HasUuids;
    public $incrementing=false;
    protected $keyType='string';
    protected $fillable=['store_id','visitor_hash','product_id','status','last_intent','last_message_at'];
    protected $hidden=['visitor_hash'];
    protected $casts=['last_message_at'=>'datetime'];
    public function store(){ return $this->belongsTo(Store::class); }
    public function product(){ return $this->belongsTo(Product::class); }
    public function messages(){ return $this->hasMany(ChatMessage::class,'session_id'); }
}
