<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorePolicyProfile extends Model
{
    protected $fillable = ['store_id', 'owner_can_edit', 'lock_version', 'draft', 'draft_updated_at'];

    protected $casts = [
        'owner_can_edit' => 'boolean',
        'lock_version' => 'integer',
        'draft' => 'array',
        'draft_updated_at' => 'datetime',
    ];
}
