<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->text('highlights')->nullable()->after('description');
            $table->string('availability', 24)->default('in_stock')->after('badge');
            $table->boolean('reviews_enabled')->default(true)->after('is_active');
            $table->boolean('ratings_visible')->default(true)->after('reviews_enabled');
            $table->boolean('reviews_visible')->default(true)->after('ratings_visible');
            $table->boolean('reviews_require_approval')->default(true)->after('reviews_visible');
        });

        Schema::create('product_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('customer_name', 100);
            $table->text('customer_email');
            $table->char('email_hash', 64);
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->char('verification_token_hash', 64)->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable()->index();
            $table->text('owner_reply')->nullable();
            $table->timestamp('owner_replied_at')->nullable();
            $table->timestamp('published_at')->nullable()->index();
            $table->char('browser_hash', 64)->nullable()->index();
            $table->timestamps();
            $table->unique(['product_id','email_hash']);
            $table->index(['store_id','product_id','status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_reviews');
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['highlights','availability','reviews_enabled','ratings_visible','reviews_visible','reviews_require_approval']);
        });
    }
};
