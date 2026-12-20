<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('store_settings', 'currency_symbol')) {
            Schema::table('store_settings', function (Blueprint $table) {
                $table->string('currency_symbol', 8)->default('₱')->after('ordering_instructions');
            });
        }

        if (! Schema::hasTable('product_inquiries')) {
            Schema::create('product_inquiries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
                $table->string('product_name_snapshot', 160);
                $table->string('variation_name', 120)->nullable();
                $table->decimal('price', 12, 2);
                $table->string('currency_symbol', 8)->default('₱');
                $table->string('customer_name', 120);
                $table->string('customer_email');
                $table->text('message');
                $table->string('status', 20)->default('pending');
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();
                $table->index(['store_id', 'status', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_inquiries');
        if (Schema::hasColumn('store_settings', 'currency_symbol')) {
            Schema::table('store_settings', fn (Blueprint $table) => $table->dropColumn('currency_symbol'));
        }
    }
};
