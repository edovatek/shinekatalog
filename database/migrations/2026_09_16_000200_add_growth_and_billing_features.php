<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') DB::statement("ALTER TABLE stores MODIFY plan ENUM('free','starter','pro') NOT NULL DEFAULT 'free'");
        Schema::table('products', function (Blueprint $table) {
            $table->string('vendor', 160)->nullable()->after('description');
            $table->string('brand', 160)->nullable()->after('vendor');
        });
        Schema::table('store_settings', function (Blueprint $table) {
            $table->string('seo_title', 70)->nullable();
            $table->string('seo_description', 180)->nullable();
            $table->string('seo_keywords', 500)->nullable();
            $table->text('social_image_url')->nullable();
            $table->boolean('robots_index')->default(true);
        });
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('plan', 20)->nullable();
            $table->string('checkout_reference')->nullable()->unique();
            $table->string('last_webhook_id')->nullable()->unique();
        });
        Schema::create('store_members', function (Blueprint $table) {
            $table->id(); $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('role', 20)->default('admin'); $table->timestamp('joined_at')->useCurrent(); $table->timestamps();
            $table->unique(['store_id','user_id']);
        });
        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id(); $table->string('provider', 30); $table->string('provider_event_id')->unique();
            $table->string('event_type', 100); $table->json('payload'); $table->timestamp('processed_at')->nullable(); $table->timestamps();
        });
        Schema::create('store_analytics_events', function (Blueprint $table) {
            $table->id(); $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('event', 30)->index(); $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('visitor_hash', 64)->nullable()->index(); $table->string('referrer_host', 255)->nullable(); $table->string('path', 500)->nullable();
            $table->timestamp('occurred_at')->useCurrent()->index();
        });
        Schema::create('custom_domains', function (Blueprint $table) {
            $table->id(); $table->foreignId('store_id')->constrained()->cascadeOnDelete(); $table->string('hostname')->unique();
            $table->string('verification_token', 80); $table->string('status', 20)->default('pending')->index();
            $table->timestamp('verified_at')->nullable(); $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_domains'); Schema::dropIfExists('store_analytics_events');
        Schema::dropIfExists('payment_webhook_events'); Schema::dropIfExists('store_members');
        Schema::table('subscriptions', fn (Blueprint $t) => $t->dropColumn(['plan','checkout_reference','last_webhook_id']));
        Schema::table('store_settings', fn (Blueprint $t) => $t->dropColumn(['seo_title','seo_description','seo_keywords','social_image_url','robots_index']));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['vendor','brand']));
        if (DB::getDriverName() === 'mysql') DB::statement("ALTER TABLE stores MODIFY plan ENUM('free','pro') NOT NULL DEFAULT 'free'");
    }
};
