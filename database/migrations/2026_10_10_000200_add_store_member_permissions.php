<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('store_members') && ! Schema::hasColumn('store_members', 'permissions')) {
            Schema::table('store_members', function (Blueprint $table): void {
                $table->json('permissions')->nullable()->after('role');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('store_members') && Schema::hasColumn('store_members', 'permissions')) {
            Schema::table('store_members', function (Blueprint $table): void {
                $table->dropColumn('permissions');
            });
        }
    }
};
