<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ChatMessage extends Model {
    protected $fillable=['session_id','sender','intent','message','resolved','product_id'];
    protected $casts=['resolved'=>'boolean'];
    public function session(){ return $this->belongsTo(ChatSession::class,'session_id'); }
    public function product(){ return $this->belongsTo(Product::class); }
}
