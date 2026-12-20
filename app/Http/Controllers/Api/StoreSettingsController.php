<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Http\Request;
use App\Services\StoreAccess;
use App\Services\PlanService;
use App\Services\ImageOptimizer;

class StoreSettingsController extends Controller
{
    public function __construct(private StoreAccess $access,private PlanService $plans,private ImageOptimizer $images) {}
    public function update(Request $request, int $store)
    {
        $owned = $this->access->find($request->user(), $store);
        if($request->hasAny(['seo_title','seo_description','seo_keywords','social_image_url','robots_index'])) abort_unless($this->plans->enabled($owned,'seo'),403,'SEO controls require Starter.');
        if($request->boolean('map_enabled')) abort_unless($this->plans->enabled($owned,'public_location_map')||$owned->settings?->map_enabled,403,'A public storefront map requires Starter. Your location details can still be saved privately.');
        $data = $request->validate([
            'contact_email' => ['nullable', 'email', 'max:255'],
            'privacy_contact_email' => ['nullable', 'email', 'max:255'],
            'inquiry_retention_days' => ['sometimes', 'integer', 'min:30', 'max:1095'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:1000'],
            'business_hours' => ['nullable', 'string', 'max:500'],
            'location_label' => ['nullable', 'string', 'max:160'],
            'location_visibility' => ['sometimes', 'in:exact,approximate,hidden'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'map_enabled' => ['sometimes', 'boolean'],
            'back_cover_background' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'back_cover_text' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'back_cover_muted' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'back_cover_accent' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'back_cover_button' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'back_cover_button_text' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'ordering_instructions' => ['nullable', 'string', 'max:3000'],
            'currency_symbol' => ['sometimes', 'required', 'string', 'max:8', 'regex:/^\S+$/u'],
            'facebook_url' => ['nullable', 'url', 'max:500'],
            'instagram_url' => ['nullable', 'url', 'max:500'],
            'tiktok_url' => ['nullable', 'url', 'max:500'],
            'nav_color' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'accent_color' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'background_color' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'nav_text_color' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'button_color' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'button_text_color' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'button_hover_color' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'section_color' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'theme_preset' => ['sometimes', 'string', 'max:30'],
            'template_key' => ['sometimes', 'in:minimal,modern-grid,boutique,food,electronics,beauty'],
            'visible_sections' => ['sometimes', 'array:announcement,hero,categoryShortcuts,storeStory'],
            'visible_sections.announcement' => ['sometimes', 'boolean'],
            'visible_sections.hero' => ['sometimes', 'boolean'],
            'visible_sections.categoryShortcuts' => ['sometimes', 'boolean'],
            'visible_sections.storeStory' => ['sometimes', 'boolean'],
            'logo_path' => ['nullable', 'url', 'max:2048'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:180'],
            'seo_keywords' => ['nullable', 'string', 'max:500'],
            'social_image_url' => ['nullable', 'url', 'max:2048'],
            'robots_index' => ['sometimes', 'boolean'],
        ]);

        $values = collect($data)->only([
            'contact_email', 'privacy_contact_email', 'inquiry_retention_days', 'phone', 'address', 'business_hours',
            'location_label', 'location_visibility', 'latitude', 'longitude', 'map_enabled',
            'back_cover_background', 'back_cover_text', 'back_cover_muted', 'back_cover_accent', 'back_cover_button', 'back_cover_button_text',
            'ordering_instructions', 'currency_symbol',
            'nav_color', 'nav_text_color', 'accent_color', 'background_color', 'button_color',
            'button_text_color', 'button_hover_color', 'section_color', 'theme_preset', 'template_key', 'visible_sections', 'logo_path',
            'seo_title', 'seo_description', 'seo_keywords', 'social_image_url', 'robots_index',
        ])->all();
        if ($request->hasAny(['facebook_url', 'instagram_url', 'tiktok_url'])) {
            $values['social_links'] = array_filter([
                'facebook' => $data['facebook_url'] ?? null,
                'instagram' => $data['instagram_url'] ?? null,
                'tiktok' => $data['tiktok_url'] ?? null,
            ]);
        }

        $oldLogo = $owned->settings?->logo_path;
        $settings = $owned->settings()->updateOrCreate(
            ['store_id' => $owned->id],
            $values
        );
        if (array_key_exists('logo_path', $values) && $oldLogo && $oldLogo !== $values['logo_path']) $this->images->deleteManagedReference($oldLogo);

        return response()->json($settings->fresh());
    }
}
