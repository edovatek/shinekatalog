<?php

namespace App\Services;

use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StoreGenerator
{
    private const CATEGORIES = [
        "Women's Fashion", "Men's Fashion", 'Beauty & Personal Care', 'Health & Wellness',
        'Home & Living', 'Mobile & Gadgets', 'Computers & Accessories', 'Consumer Electronics',
        'Babies, Kids & Toys', 'Sports & Outdoors', 'Food & Beverages', 'Office & School Supplies',
    ];
    private const PRODUCTS = [
        "Women's Fashion" => ['Everyday Cotton Tee', 'Studio Essential Tee', 'Weekend Relaxed Tee'],
        'Office & School Supplies' => ['Focus Notebook', 'Everyday Ballpen', 'School Supply Set'],
    ];
    private const STOCK = [
        "Women's Fashion" => 'https://fantasyfabrics.co.zw/cdn/shop/files/1_cf526c5c-7f48-4e09-8d6f-daecb36e63a3.jpg?v=1742025540&width=1024',
        'Office & School Supplies' => 'https://images-static.nykaa.com/media/catalog/product/9/6/96a8857DILLL-8904345104565_1.jpg?tr=w-1000',
    ];

    public function reserveSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'my-store';
        $slug = $base;
        $suffix = 2;

        while (
            Store::where('slug', $slug)->exists()
            || DB::table('pending_store_claims')->where('desired_slug', $slug)->where('expires_at', '>', now())->exists()
        ) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    public function create(User $owner, string $name, ?string $reservedSlug = null): Store
    {
        return DB::transaction(function () use ($owner, $name, $reservedSlug) {
            $slug = $reservedSlug ?: $this->reserveSlug($name);
            if (Store::where('slug', $slug)->exists()) {
                $slug = $this->reserveSlug($name);
            }

            $store = $owner->stores()->create([
                'name' => $name,
                'slug' => $slug,
                'plan' => 'free',
                'status' => 'draft',
            ]);
            $store->subscription()->create(['status' => 'free', 'plan' => 'free']);
            $store->settings()->create([
                'contact_email' => $owner->email,
                'ordering_instructions' => 'Choose a product and variation, then send an inquiry to the store owner.',
            ]);

            foreach (self::CATEGORIES as $position => $categoryName) {
                $category = $store->categories()->create(['name' => $categoryName, 'position' => $position]);
                foreach (self::PRODUCTS[$categoryName] ?? [] as $index => $productName) {
                    $sampleGroup = $categoryName === 'Office & School Supplies' ? 1 : 0;
                    $price = 18 + ($sampleGroup * 7) + ($index * 4);
                    $product = $store->products()->create([
                        'category_id' => $category->id,
                        'name' => $productName,
                        'description' => "A curated ".strtolower($productName)." from {$store->name}.",
                        'price' => $price,
                        'badge' => $index === 0 ? 'New' : null,
                        'position' => $index,
                    ]);
                    $product->images()->create([
                        'disk' => 'external',
                        'path' => self::STOCK[$categoryName],
                        'alt_text' => $productName,
                        'position' => 0,
                    ]);
                    $product->variations()->createMany([
                        ['name' => 'Standard', 'price' => $price, 'position' => 0],
                        ['name' => 'Premium', 'price' => $price + 8, 'position' => 1],
                        ['name' => 'Gift-ready', 'price' => $price + 12, 'position' => 2],
                    ]);
                }
            }

            $store->heroSlides()->createMany([
                ['eyebrow' => 'New collection', 'title' => "{$store->name}, made to be discovered.", 'copy' => 'A polished collection chosen for everyday living.', 'button_label' => 'Shop Collection', 'image_path' => self::STOCK["Women's Fashion"], 'position' => 0],
                ['eyebrow' => 'Desk essentials', 'title' => 'Write, plan, and create.', 'copy' => 'Discover notebooks, pens, and practical stationery for everyday ideas.', 'button_label' => 'Browse Stationery', 'image_path' => self::STOCK['Office & School Supplies'], 'position' => 1],
            ]);

            return $store;
        });
    }
}
