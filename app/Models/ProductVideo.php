<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
class ProductVideo extends Model {
    protected $fillable=['store_id','product_id','disk','status','source_path','path','poster_path','duration_seconds','size_bytes','error'];
    protected $hidden=['source_path'];
    protected $appends=['url','poster_url'];
    public function getUrlAttribute(): ?string {return $this->status==='ready'&&$this->path?Storage::disk($this->disk)->url($this->path):null;}
    public function getPosterUrlAttribute(): ?string {return $this->status==='ready'&&$this->poster_path?Storage::disk($this->disk)->url($this->poster_path):null;}
}
