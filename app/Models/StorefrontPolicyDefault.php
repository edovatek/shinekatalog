<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorefrontPolicyDefault extends Model
{
    protected $fillable = ['revision', 'core_documents', 'documents', 'updated_by'];

    protected $casts = [
        'revision' => 'integer',
        'core_documents' => 'array',
        'documents' => 'array',
    ];
}
