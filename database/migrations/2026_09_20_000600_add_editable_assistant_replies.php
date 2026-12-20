<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['product_details_reply','price_reply','ordering_reply','payment_reply','delivery_reply','contact_reply'] as $column) {
            if (! Schema::hasColumn('chat_settings', $column)) {
                Schema::table('chat_settings', fn (Blueprint $table) => $table->text($column)->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (['product_details_reply','price_reply','ordering_reply','payment_reply','delivery_reply','contact_reply'] as $column) {
            if (Schema::hasColumn('chat_settings', $column)) {
                Schema::table('chat_settings', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
