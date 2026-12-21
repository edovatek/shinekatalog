<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreSetupTour extends Model
{
    protected $fillable = ['store_id', 'version', 'step', 'status', 'enabled', 'confirmed_at', 'offered_at', 'started_at', 'completed_at', 'updated_by'];

    protected $casts = [
        'enabled' => 'boolean',
        'version' => 'integer',
        'step' => 'integer',
        'confirmed_at' => 'datetime',
        'offered_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];
}
