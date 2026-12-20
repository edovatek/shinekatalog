<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('store_settings', 'visible_sections')) {
            Schema::table('store_settings', function (Blueprint $table) {
                $table->json('visible_sections')->nullable()->after('template_key');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('store_settings', 'visible_sections')) {
            Schema::table('store_settings', fn (Blueprint $table) => $table->dropColumn('visible_sections'));
        }
    }
};
