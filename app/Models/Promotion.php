<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Promotion extends Model {
    protected $guarded=[];
    protected $casts=['is_active'=>'boolean','starts_at'=>'datetime','ends_at'=>'datetime'];
    public function isAvailable(): bool { return $this->is_active && (!$this->starts_at || $this->starts_at->lte(now())) && (!$this->ends_at || $this->ends_at->gte(now())); }
}
