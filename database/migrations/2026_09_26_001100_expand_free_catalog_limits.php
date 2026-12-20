<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('plan_definitions')) {
            DB::table('plan_definitions')->where('code', 'free')->update([
                'product_limit' => 9,
                'images_per_product' => 3,
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('plan_definitions')) {
            DB::table('plan_definitions')->where('code', 'free')->update([
                'product_limit' => 6,
                'images_per_product' => 1,
                'updated_at' => now(),
            ]);
        }
    }
};
