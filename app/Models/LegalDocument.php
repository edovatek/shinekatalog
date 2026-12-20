<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LegalDocument extends Model {
    protected $fillable=['slug','title','version','summary','content','effective_at','is_active'];
    protected $casts=['effective_at'=>'datetime','is_active'=>'boolean'];
}
