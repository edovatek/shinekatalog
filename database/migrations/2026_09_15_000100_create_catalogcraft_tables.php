<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            // A string avoids SQLite CHECK constraints becoming stale as plan
            // names evolve. MySQL receives its stricter enum in later rollout
            // migrations, while tests remain production-behavior compatible.
            $table->string('plan', 20)->default('free')->index();
            $table->enum('status', ['draft', 'published', 'suspended'])->default('draft')->index();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['owner_id', 'status']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('provider')->nullable();
            $table->string('provider_reference')->nullable()->unique();
            $table->enum('status', ['free', 'trialing', 'active', 'past_due', 'cancelled'])->default('free')->index();
            $table->timestamp('renews_at')->nullable();
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['store_id', 'name']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->text('description');
            $table->decimal('price', 12, 2)->default(0);
            $table->string('badge', 24)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['store_id', 'category_id', 'is_active']);
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('disk')->default('public');
            $table->text('path');
            $table->string('alt_text', 180)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['product_id', 'position']);
        });

        Schema::create('product_variations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->decimal('price', 12, 2);
            $table->string('sku', 80)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['product_id', 'position']);
        });

        Schema::create('hero_slides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('eyebrow', 100)->nullable();
            $table->string('title', 180);
            $table->text('copy')->nullable();
            $table->string('button_label', 60)->default('Shop Collection');
            $table->text('image_path')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('store_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('nav_color', 20)->default('#ffffff');
            $table->string('accent_color', 20)->default('#6d28d9');
            $table->string('background_color', 20)->default('#ffffff');
            $table->text('logo_path')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->json('social_links')->nullable();
            $table->text('ordering_instructions')->nullable();
            $table->timestamps();
        });

        Schema::create('store_backups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk')->default('local');
            $table->text('path');
            $table->string('checksum', 64);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('schema_version', 20)->default('1.0');
            $table->enum('status', ['creating', 'ready', 'failed'])->default('creating')->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
            $table->index(['store_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_backups');
        Schema::dropIfExists('store_settings');
        Schema::dropIfExists('hero_slides');
        Schema::dropIfExists('product_variations');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('stores');
    }
};
