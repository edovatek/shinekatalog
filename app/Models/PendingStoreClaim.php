<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PendingStoreClaim extends Model
{
    protected $fillable = ['user_id', 'store_name', 'desired_slug', 'expires_at'];
    protected $casts = ['expires_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
