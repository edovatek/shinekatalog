<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Store extends Model
{
    use HasFactory;

    protected $fillable = ['owner_id', 'name', 'slug', 'plan', 'status', 'published_at', 'merchant_certified_at', 'merchant_certified_by', 'merchant_terms_version'];
    protected $casts = ['published_at' => 'datetime', 'merchant_certified_at' => 'datetime'];

    public function owner() { return $this->belongsTo(User::class, 'owner_id'); }
    public function members() { return $this->belongsToMany(User::class, 'store_members')->withPivot(['role','permissions','invited_by','joined_at'])->withTimestamps(); }
    public function categories() { return $this->hasMany(Category::class)->orderBy('position'); }
    public function products() { return $this->hasMany(Product::class)->orderBy('position'); }
    public function heroSlides() { return $this->hasMany(HeroSlide::class)->orderBy('position'); }
    public function settings() { return $this->hasOne(StoreSetting::class); }
    public function subscription() { return $this->hasOne(Subscription::class); }
    public function backups() { return $this->hasMany(StoreBackup::class); }
    public function customDomains() { return $this->hasMany(CustomDomain::class); }
    public function paymentOrders() { return $this->hasMany(PaymentOrder::class); }
    public function invoices() { return $this->hasMany(Invoice::class); }
    public function chatSettings() { return $this->hasOne(ChatSetting::class); }
    public function faqs() { return $this->hasMany(StoreFaq::class)->orderBy('position'); }
    public function chatSessions() { return $this->hasMany(ChatSession::class); }
    public function productInquiries() { return $this->hasMany(ProductInquiry::class); }
    public function reviews() { return $this->hasMany(ProductReview::class); }
}
