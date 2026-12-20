<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('pending_store_claims')) {
            Schema::create('pending_store_claims', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
                $table->string('store_name', 120);
                $table->string('desired_slug', 140)->unique();
                $table->dateTime('expires_at')->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('email_verification_tokens')) {
            Schema::create('email_verification_tokens', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
                $table->string('token_hash', 64)->unique();
                $table->dateTime('expires_at')->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('store_analytics_events', 'event_date')) {
            Schema::table('store_analytics_events', function (Blueprint $table) {
                $table->date('event_date')->nullable()->after('occurred_at')->index();
            });
        }
        if (! Schema::hasColumn('store_analytics_events', 'dedupe_key')) {
            Schema::table('store_analytics_events', function (Blueprint $table) {
                $table->string('dedupe_key', 64)->nullable()->after('event_date')->unique();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('store_analytics_events', 'dedupe_key')) {
            Schema::table('store_analytics_events', fn (Blueprint $table) => $table->dropColumn('dedupe_key'));
        }
        if (Schema::hasColumn('store_analytics_events', 'event_date')) {
            Schema::table('store_analytics_events', fn (Blueprint $table) => $table->dropColumn('event_date'));
        }
        Schema::dropIfExists('email_verification_tokens');
        Schema::dropIfExists('pending_store_claims');
    }
};
