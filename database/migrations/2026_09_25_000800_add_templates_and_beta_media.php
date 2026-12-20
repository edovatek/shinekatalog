<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('store_settings', 'template_key')) {
            Schema::table('store_settings', function (Blueprint $table) {
                $table->string('template_key', 40)->default('minimal')->after('theme_preset');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('store_settings', 'template_key')) {
            Schema::table('store_settings', fn (Blueprint $table) => $table->dropColumn('template_key'));
        }
    }
};
