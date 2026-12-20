<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class HeroSlide extends Model {
    protected $fillable = ['store_id','eyebrow','title','copy','button_label','image_path','position'];
    public function store(){ return $this->belongsTo(Store::class); }
}
