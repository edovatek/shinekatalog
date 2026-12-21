<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tables behind the team-invitation (V35/V36) and creative-service (V33) routes,
 * whose controllers and schema were missing from the API. Every step checks for
 * existing tables/columns so it is safe on databases that already have some of them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('store_invitations')) {
            Schema::create('store_invitations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->string('email');
                $table->string('role', 40);
                $table->json('permissions');
                $table->string('token_hash', 64)->unique();
                $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('expires_at');
                $table->timestamp('accepted_at')->nullable();
                $table->timestamp('declined_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();
                $table->index(['store_id', 'email']);
            });
        }

        $columns = [
            'services' => fn (Blueprint $t) => $t->text('services')->nullable(),
            'setup_step' => fn (Blueprint $t) => $t->unsignedTinyInteger('setup_step')->nullable(),
            'estimate_amount_centavos' => fn (Blueprint $t) => $t->unsignedInteger('estimate_amount_centavos')->nullable(),
            'estimate_lines' => fn (Blueprint $t) => $t->text('estimate_lines')->nullable(),
            'assessment' => fn (Blueprint $t) => $t->text('assessment')->nullable(),
            'automation_status' => fn (Blueprint $t) => $t->string('automation_status', 40)->nullable(),
            'external_processing_consent' => fn (Blueprint $t) => $t->boolean('external_processing_consent')->default(false),
            'payment_method' => fn (Blueprint $t) => $t->string('payment_method', 20)->nullable(),
            'payment_reference' => fn (Blueprint $t) => $t->string('payment_reference', 80)->nullable(),
            'payment_submitted_at' => fn (Blueprint $t) => $t->timestamp('payment_submitted_at')->nullable(),
            'revision_count' => fn (Blueprint $t) => $t->unsignedSmallInteger('revision_count')->default(0),
            'revision_action' => fn (Blueprint $t) => $t->string('revision_action', 30)->nullable(),
            'revision_note' => fn (Blueprint $t) => $t->text('revision_note')->nullable(),
            'completed_at' => fn (Blueprint $t) => $t->timestamp('completed_at')->nullable(),
            'owner_read_message_id' => fn (Blueprint $t) => $t->unsignedBigInteger('owner_read_message_id')->nullable(),
            'support_read_message_id' => fn (Blueprint $t) => $t->unsignedBigInteger('support_read_message_id')->nullable(),
        ];
        foreach ($columns as $name => $define) {
            if (! Schema::hasColumn('creative_service_requests', $name)) {
                Schema::table('creative_service_requests', fn (Blueprint $t) => $define($t));
            }
        }

        if (! Schema::hasTable('creative_service_messages')) {
            Schema::create('creative_service_messages', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('creative_service_request_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('role', 12); // owner | support | system
                $table->text('body');
                $table->timestamps();
                $table->index(['creative_service_request_id', 'created_at'], 'creative_messages_request_created');
            });
        }

        if (! Schema::hasTable('creative_service_files')) {
            Schema::create('creative_service_files', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('creative_service_request_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('kind', 12); // source | receipt | proof | final
                $table->string('path');
                $table->string('original_name');
                $table->string('mime', 100);
                $table->unsignedBigInteger('size');
                $table->unsignedInteger('width')->nullable();
                $table->unsignedInteger('height')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('creative_service_rates')) {
            Schema::create('creative_service_rates', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 40)->unique();
                $table->string('label', 120);
                $table->string('description', 500)->nullable();
                $table->string('unit', 20)->default('per_item'); // per_item | per_request
                $table->unsignedInteger('price_centavos');
                $table->string('automation_key', 40)->nullable();
                $table->boolean('auto_quote_enabled')->default(false);
                $table->string('auto_quote_scope', 500)->nullable();
                $table->unsignedSmallInteger('auto_quote_days')->default(3);
                $table->unsignedSmallInteger('auto_quote_revisions')->default(1);
                $table->unsignedSmallInteger('sort_order')->default(100);
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
            $now = now();
            DB::table('creative_service_rates')->insert([
                ['code' => 'photo_cleanup', 'label' => 'Photo cleanup', 'description' => 'Crop, straighten, resize and balance light for catalog use.', 'unit' => 'per_item', 'price_centavos' => 4900, 'automation_key' => 'photo_cleanup', 'auto_quote_enabled' => false, 'auto_quote_scope' => 'Crop, straighten and resize each photo to the catalog standard without changing the product.', 'auto_quote_days' => 2, 'auto_quote_revisions' => 1, 'sort_order' => 10, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
                ['code' => 'background_removal', 'label' => 'Background and detail', 'description' => 'Clean white or soft background while keeping true product colors.', 'unit' => 'per_item', 'price_centavos' => 7900, 'automation_key' => 'background_removal', 'auto_quote_enabled' => false, 'auto_quote_scope' => 'Replace the background with a clean catalog background and keep the real product colors.', 'auto_quote_days' => 3, 'auto_quote_revisions' => 1, 'sort_order' => 20, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
                ['code' => 'product_setup', 'label' => 'Product listing setup', 'description' => 'We enter names, prices, descriptions and photos for you.', 'unit' => 'per_item', 'price_centavos' => 9900, 'automation_key' => null, 'auto_quote_enabled' => false, 'auto_quote_scope' => null, 'auto_quote_days' => 5, 'auto_quote_revisions' => 1, 'sort_order' => 30, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
                ['code' => 'catalog_design', 'label' => 'Catalog design', 'description' => 'Hero banner, story and layout tailored to your brand.', 'unit' => 'per_request', 'price_centavos' => 149900, 'automation_key' => null, 'auto_quote_enabled' => false, 'auto_quote_scope' => null, 'auto_quote_days' => 7, 'auto_quote_revisions' => 2, 'sort_order' => 40, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
                ['code' => 'minimum', 'label' => 'Minimum order', 'description' => 'Smallest total charged for one request.', 'unit' => 'per_request', 'price_centavos' => 9900, 'automation_key' => null, 'auto_quote_enabled' => false, 'auto_quote_scope' => null, 'auto_quote_days' => 3, 'auto_quote_revisions' => 0, 'sort_order' => 999, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }

        if (! Schema::hasTable('creative_payment_methods')) {
            Schema::create('creative_payment_methods', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 20)->unique(); // gcash | maya
                $table->string('recipient_name', 120)->default('');
                $table->string('qr_path')->nullable();
                $table->boolean('active')->default(false);
                $table->timestamps();
            });
            $now = now();
            DB::table('creative_payment_methods')->insert([
                ['code' => 'gcash', 'recipient_name' => '', 'active' => false, 'created_at' => $now, 'updated_at' => $now],
                ['code' => 'maya', 'recipient_name' => '', 'active' => false, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('creative_payment_methods');
        Schema::dropIfExists('creative_service_rates');
        Schema::dropIfExists('creative_service_files');
        Schema::dropIfExists('creative_service_messages');
        foreach (['services', 'setup_step', 'estimate_amount_centavos', 'estimate_lines', 'assessment', 'automation_status', 'external_processing_consent', 'payment_method', 'payment_reference', 'payment_submitted_at', 'revision_count', 'revision_action', 'revision_note', 'completed_at', 'owner_read_message_id', 'support_read_message_id'] as $column) {
            if (Schema::hasColumn('creative_service_requests', $column)) {
                Schema::table('creative_service_requests', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
        Schema::dropIfExists('store_invitations');
    }
};
