<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('subscription_tax_rates')) {
            Schema::create('subscription_tax_rates', function (Blueprint $table) {
                $table->id();
                $table->string('label', 40)->default('Tax');
                $table->unsignedSmallInteger('rate_basis_points')->default(0);
                $table->boolean('enabled')->default(false);
                $table->boolean('prices_include_tax')->default(false);
                $table->dateTime('effective_at')->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('payment_orders')) {
            Schema::table('payment_orders', function (Blueprint $table) {
                if (!Schema::hasColumn('payment_orders', 'subtotal_amount_centavos')) $table->unsignedInteger('subtotal_amount_centavos')->default(0);
                if (!Schema::hasColumn('payment_orders', 'tax_amount_centavos')) $table->unsignedInteger('tax_amount_centavos')->default(0);
                if (!Schema::hasColumn('payment_orders', 'taxable_amount_centavos')) $table->unsignedInteger('taxable_amount_centavos')->default(0);
                if (!Schema::hasColumn('payment_orders', 'tax_label')) $table->string('tax_label', 40)->nullable();
                if (!Schema::hasColumn('payment_orders', 'tax_rate_basis_points')) $table->unsignedSmallInteger('tax_rate_basis_points')->default(0);
                if (!Schema::hasColumn('payment_orders', 'prices_include_tax')) $table->boolean('prices_include_tax')->default(false);
                if (!Schema::hasColumn('payment_orders', 'payment_method')) $table->string('payment_method', 20)->default('paymongo')->index();
                if (!Schema::hasColumn('payment_orders', 'customer_reference')) $table->string('customer_reference', 120)->nullable()->unique();
                if (!Schema::hasColumn('payment_orders', 'proof_path')) $table->text('proof_path')->nullable();
                if (!Schema::hasColumn('payment_orders', 'submitted_at')) $table->dateTime('submitted_at')->nullable();
                if (!Schema::hasColumn('payment_orders', 'received_at')) $table->dateTime('received_at')->nullable();
                if (!Schema::hasColumn('payment_orders', 'verified_at')) $table->dateTime('verified_at')->nullable();
                if (!Schema::hasColumn('payment_orders', 'verified_by')) $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                if (!Schema::hasColumn('payment_orders', 'verification_note')) $table->string('verification_note', 1000)->nullable();
            });
        }

        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (!Schema::hasColumn('invoices', 'subtotal_amount_centavos')) $table->unsignedInteger('subtotal_amount_centavos')->default(0);
                if (!Schema::hasColumn('invoices', 'taxable_amount_centavos')) $table->unsignedInteger('taxable_amount_centavos')->default(0);
                if (!Schema::hasColumn('invoices', 'tax_amount_centavos')) $table->unsignedInteger('tax_amount_centavos')->default(0);
                if (!Schema::hasColumn('invoices', 'tax_label')) $table->string('tax_label', 40)->nullable();
                if (!Schema::hasColumn('invoices', 'tax_rate_basis_points')) $table->unsignedSmallInteger('tax_rate_basis_points')->default(0);
                if (!Schema::hasColumn('invoices', 'prices_include_tax')) $table->boolean('prices_include_tax')->default(false);
                if (!Schema::hasColumn('invoices', 'payment_method')) $table->string('payment_method', 20)->default('paymongo');
            });
        }

        if (Schema::hasTable('subscriptions') && !Schema::hasColumn('subscriptions', 'billing_anchor_day')) {
            Schema::table('subscriptions', fn (Blueprint $table) => $table->unsignedTinyInteger('billing_anchor_day')->nullable());
        }

        if (Schema::hasTable('platform_settings')) {
            DB::table('platform_settings')->insertOrIgnore([
                'key' => 'subscription_payment_methods',
                'value' => json_encode(['paymongo_enabled' => true, 'paymongo_message' => 'PayMongo checkout is temporarily unavailable. Please use QR payment.', 'qr_enabled' => false, 'qr_recipient' => '', 'qr_instructions' => 'Pay the exact amount shown and submit the transaction reference for verification.', 'qr_path' => null]),
                'updated_at' => now(), 'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_tax_rates');
        if (Schema::hasTable('payment_orders')) Schema::table('payment_orders', function (Blueprint $table) {
            if (Schema::hasColumn('payment_orders','verified_by')) $table->dropConstrainedForeignId('verified_by');
            foreach (['subtotal_amount_centavos','tax_amount_centavos','taxable_amount_centavos','tax_label','tax_rate_basis_points','prices_include_tax','payment_method','customer_reference','proof_path','submitted_at','received_at','verified_at','verification_note'] as $column) if (Schema::hasColumn('payment_orders',$column)) $table->dropColumn($column);
        });
        if (Schema::hasTable('invoices')) Schema::table('invoices', function (Blueprint $table) {
            foreach (['subtotal_amount_centavos','taxable_amount_centavos','tax_amount_centavos','tax_label','tax_rate_basis_points','prices_include_tax','payment_method'] as $column) if (Schema::hasColumn('invoices',$column)) $table->dropColumn($column);
        });
        if (Schema::hasTable('subscriptions') && Schema::hasColumn('subscriptions','billing_anchor_day')) Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn('billing_anchor_day'));
    }
};
