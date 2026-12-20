<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PlanDefinition extends Model {
    protected $primaryKey='code'; public $incrementing=false; protected $keyType='string';
    protected $guarded=[];
    protected $casts=['is_active'=>'boolean','analytics_enabled'=>'boolean','seo_enabled'=>'boolean','csv_enabled'=>'boolean','custom_domains_enabled'=>'boolean','assistant_enabled'=>'boolean'];
}
