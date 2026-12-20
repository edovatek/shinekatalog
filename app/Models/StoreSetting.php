<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StoreSetting extends Model {
    protected $fillable = ['store_id','nav_color','nav_text_color','accent_color','background_color','button_color','button_text_color','button_hover_color','section_color','theme_preset','template_key','visible_sections','logo_path','contact_email','privacy_contact_email','inquiry_retention_days','phone','address','business_hours','location_label','location_visibility','latitude','longitude','map_enabled','back_cover_background','back_cover_text','back_cover_muted','back_cover_accent','back_cover_button','back_cover_button_text','social_links','ordering_instructions','currency_symbol','seo_title','seo_description','seo_keywords','social_image_url','robots_index'];
    protected $casts = ['social_links'=>'array','visible_sections'=>'array','robots_index'=>'boolean','map_enabled'=>'boolean','latitude'=>'decimal:7','longitude'=>'decimal:7'];
    public function store(){ return $this->belongsTo(Store::class); }
}
