<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Restores the tables behind four controllers that routes/api.php references:
 * SetupTourController, StorefrontPolicyController, ProductFavoriteController
 * and OwnerActivityController (the last one needs no table of its own).
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('store_setup_tours')) {
            Schema::create('store_setup_tours', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->unique()->constrained()->cascadeOnDelete();
                $table->unsignedInteger('version')->default(1);
                $table->unsignedTinyInteger('step')->default(1);
                // not_started | in_progress | skipped | completed
                $table->string('status', 20)->default('not_started');
                $table->boolean('enabled')->default(true);
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamp('offered_at')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('storefront_policy_defaults')) {
            Schema::create('storefront_policy_defaults', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('revision')->unique();
                $table->json('core_documents');
                $table->json('documents');
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('store_policy_profiles')) {
            Schema::create('store_policy_profiles', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->unique()->constrained()->cascadeOnDelete();
                $table->boolean('owner_can_edit')->default(false);
                $table->unsignedInteger('lock_version')->default(1);
                $table->json('draft')->nullable();
                $table->timestamp('draft_updated_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('store_policy_versions')) {
            Schema::create('store_policy_versions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('version');
                $table->unsignedInteger('template_revision')->default(1);
                $table->json('core_documents');
                $table->json('documents');
                $table->string('privacy_contact_email')->nullable();
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['store_id', 'version']);
            });
        }

        if (! Schema::hasTable('product_favorites')) {
            Schema::create('product_favorites', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('product_id')->constrained()->cascadeOnDelete();
                // Keyed hash of the anonymous browser id; the raw id is never stored.
                $table->char('visitor_hash', 64);
                $table->timestamps();
                $table->unique(['product_id', 'visitor_hash']);
                $table->index(['store_id', 'visitor_hash']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_favorites');
        Schema::dropIfExists('store_policy_versions');
        Schema::dropIfExists('store_policy_profiles');
        Schema::dropIfExists('storefront_policy_defaults');
        Schema::dropIfExists('store_setup_tours');
    }
};
