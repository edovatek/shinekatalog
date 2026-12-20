<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // MySQL auto-commits most schema changes. These guards let this migration
        // safely resume if an earlier run stopped halfway through.
        if (! Schema::hasColumn('users', 'platform_role')) {
            Schema::table('users', fn (Blueprint $table) => $table->string('platform_role', 20)->default('user')->index());
        }
        if (! Schema::hasColumn('users', 'account_status')) {
            Schema::table('users', fn (Blueprint $table) => $table->string('account_status', 20)->default('active')->index());
        }
        if (! Schema::hasColumn('users', 'last_login_at')) {
            Schema::table('users', fn (Blueprint $table) => $table->dateTime('last_login_at')->nullable());
        }
        if (! Schema::hasColumn('products', 'plan_locked')) {
            Schema::table('products', fn (Blueprint $table) => $table->boolean('plan_locked')->default(false)->index());
        }
        if (! Schema::hasColumn('subscriptions', 'expired_at')) {
            Schema::table('subscriptions', fn (Blueprint $table) => $table->dateTime('expired_at')->nullable()->index());
        }

        if (! Schema::hasTable('plan_definitions')) {
            Schema::create('plan_definitions', function (Blueprint $table) {
                $table->string('code', 20)->primary();
                $table->string('name', 60);
                $table->unsignedInteger('amount_centavos')->default(0);
                $table->unsignedSmallInteger('term_days')->default(30);
                $table->unsignedSmallInteger('product_limit');
                $table->unsignedSmallInteger('images_per_product');
                $table->unsignedSmallInteger('admin_limit');
                $table->boolean('analytics_enabled')->default(false);
                $table->boolean('seo_enabled')->default(false);
                $table->boolean('csv_enabled')->default(false);
                $table->boolean('custom_domains_enabled')->default(false);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        foreach ([
            ['code'=>'free','name'=>'Free','amount_centavos'=>0,'term_days'=>30,'product_limit'=>9,'images_per_product'=>3,'admin_limit'=>1,'analytics_enabled'=>false,'seo_enabled'=>false,'csv_enabled'=>false,'custom_domains_enabled'=>false,'is_active'=>true],
            ['code'=>'starter','name'=>'Starter','amount_centavos'=>29900,'term_days'=>30,'product_limit'=>50,'images_per_product'=>5,'admin_limit'=>3,'analytics_enabled'=>true,'seo_enabled'=>true,'csv_enabled'=>true,'custom_domains_enabled'=>true,'is_active'=>true],
        ] as $plan) {
            $planExists = DB::table('plan_definitions')->where('code', $plan['code'])->exists();
            $values = [...$plan, 'updated_at' => now()];
            if (! $planExists) {
                $values['created_at'] = now();
            }
            DB::table('plan_definitions')->updateOrInsert(
                ['code' => $plan['code']],
                $values
            );
        }

        if (! Schema::hasTable('promotions')) {
            Schema::create('promotions', function (Blueprint $table) {
                $table->id();
                $table->string('plan_code', 20);
                $table->string('name', 100);
                $table->unsignedInteger('sale_amount_centavos');
                $table->boolean('is_active')->default(false)->index();
                $table->dateTime('starts_at')->nullable();
                $table->dateTime('ends_at')->nullable();
                $table->timestamps();
                $table->foreign('plan_code')->references('code')->on('plan_definitions')->cascadeOnUpdate()->restrictOnDelete();
            });
        }
        $promotionKey = ['plan_code'=>'starter','name'=>'Starter Launch Sale'];
        $promotionExists = DB::table('promotions')->where($promotionKey)->exists();
        $promotionValues = ['sale_amount_centavos'=>14900,'is_active'=>false,'updated_at'=>now()];
        if (! $promotionExists) {
            $promotionValues['created_at'] = now();
        }
        DB::table('promotions')->updateOrInsert($promotionKey, $promotionValues);

        if (! Schema::hasTable('payment_orders')) {
            Schema::create('payment_orders', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('promotion_id')->nullable()->constrained('promotions')->nullOnDelete();
                $table->string('plan_code', 20);
                $table->unsignedInteger('regular_amount_centavos');
                $table->unsignedInteger('discount_amount_centavos')->default(0);
                $table->unsignedInteger('charged_amount_centavos');
                $table->string('currency', 3)->default('PHP');
                $table->string('status', 20)->default('pending')->index();
                $table->string('checkout_reference')->nullable()->unique();
                $table->string('provider_payment_id')->nullable()->index();
                $table->dateTime('paid_at')->nullable()->index();
                $table->timestamps();
                $table->index(['store_id','status']);
            });
        }

        if (! Schema::hasTable('invoices')) {
            Schema::create('invoices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('payment_order_id')->unique()->constrained()->cascadeOnDelete();
                $table->string('receipt_number', 40)->unique();
                $table->string('plan_code', 20);
                $table->unsignedInteger('regular_amount_centavos');
                $table->unsignedInteger('discount_amount_centavos')->default(0);
                $table->unsignedInteger('amount_paid_centavos');
                $table->string('currency', 3)->default('PHP');
                $table->string('status', 20)->default('paid')->index();
                // DATETIME avoids the implicit TIMESTAMP defaults imposed by
                // older MySQL/MariaDB builds bundled with some XAMPP releases.
                $table->dateTime('paid_at');
                $table->dateTime('period_starts_at');
                $table->dateTime('period_ends_at');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('subscription_reminders')) {
            Schema::create('subscription_reminders', function (Blueprint $table) {
                $table->id();
                $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
                $table->unsignedTinyInteger('days_before');
                $table->dateTime('sent_at');
                $table->timestamps();
                $table->unique(['subscription_id','days_before']);
            });
        }

        if (! Schema::hasTable('audit_logs')) {
            Schema::create('audit_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action', 100)->index();
                $table->string('target_type', 120);
                $table->unsignedBigInteger('target_id')->nullable();
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();
                $table->index(['target_type','target_id']);
            });
        }

        // The original SQLite enum compiles to CHECK(plan IN ('free','pro')).
        // MySQL was widened in the previous migration, but SQLite must have
        // that check removed before tests or local SQLite installs can write
        // the new Starter value. Laravel rebuilds the SQLite table safely.
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('stores', function (Blueprint $table) {
                $table->string('plan', 20)->default('free')->change();
            });
        }

        DB::table('stores')->where('plan','pro')->update(['plan'=>'starter']);
        DB::table('subscriptions')->where('plan','pro')->update(['plan'=>'starter']);
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE stores MODIFY plan ENUM('free','starter') NOT NULL DEFAULT 'free'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE stores MODIFY plan ENUM('free','starter','pro') NOT NULL DEFAULT 'free'");
        }
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('subscription_reminders');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('payment_orders');
        Schema::dropIfExists('promotions');
        Schema::dropIfExists('plan_definitions');
        if (Schema::hasColumn('subscriptions', 'expired_at')) {
            Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn('expired_at'));
        }
        if (Schema::hasColumn('products', 'plan_locked')) {
            Schema::table('products', fn (Blueprint $table) => $table->dropColumn('plan_locked'));
        }
        foreach (['platform_role','account_status','last_login_at'] as $column) {
            if (Schema::hasColumn('users', $column)) {
                Schema::table('users', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
