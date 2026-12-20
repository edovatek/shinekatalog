<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('payment_orders')) return;
        if (!Schema::hasColumn('payment_orders', 'expires_at')) {
            Schema::table('payment_orders', fn (Blueprint $table) => $table->dateTime('expires_at')->nullable()->index());
        }
        DB::table('payment_orders')->whereNull('expires_at')
            ->whereIn('status', ['pending', 'rejected'])->orderBy('id')->chunkById(500, function ($orders) {
                foreach ($orders as $order) {
                    DB::table('payment_orders')->where('id', $order->id)->update([
                        'expires_at' => \Carbon\Carbon::parse($order->created_at)->addHours(24),
                    ]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasTable('payment_orders') && Schema::hasColumn('payment_orders', 'expires_at')) {
            Schema::table('payment_orders', fn (Blueprint $table) => $table->dropColumn('expires_at'));
        }
    }
};
