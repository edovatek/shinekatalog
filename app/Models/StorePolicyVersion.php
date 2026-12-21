<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorePolicyVersion extends Model
{
    protected $fillable = ['store_id', 'version', 'template_revision', 'core_documents', 'documents', 'privacy_contact_email', 'actor_id'];

    protected $casts = [
        'version' => 'integer',
        'template_revision' => 'integer',
        'core_documents' => 'array',
        'documents' => 'array',
    ];
}
