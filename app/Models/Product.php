<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Product extends Model {
    protected $fillable = ['store_id','category_id','name','description','highlights','vendor','brand','price','badge','availability','sales_channel','external_purchase_url','external_button_label','is_active','reviews_enabled','ratings_visible','reviews_visible','reviews_require_approval','position','plan_locked'];
    protected $casts = ['price'=>'decimal:2','is_active'=>'boolean','reviews_enabled'=>'boolean','ratings_visible'=>'boolean','reviews_visible'=>'boolean','reviews_require_approval'=>'boolean','plan_locked'=>'boolean'];
    public function store(){ return $this->belongsTo(Store::class); }
    public function category(){ return $this->belongsTo(Category::class); }
    public function images(){ return $this->hasMany(ProductImage::class)->orderBy('position'); }
    public function video(){ return $this->hasOne(ProductVideo::class); }
    public function variations(){ return $this->hasMany(ProductVariation::class)->orderBy('position'); }
    public function reviews(){ return $this->hasMany(ProductReview::class); }
}
