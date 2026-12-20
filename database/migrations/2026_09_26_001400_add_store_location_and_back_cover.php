<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            $table->string('business_hours', 500)->nullable();
            $table->string('location_label', 160)->nullable();
            $table->string('location_visibility', 20)->default('hidden');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('map_enabled')->default(false);
            $table->string('back_cover_background', 7)->default('#211629');
            $table->string('back_cover_text', 7)->default('#F9F6FC');
            $table->string('back_cover_muted', 7)->default('#CFC5D5');
            $table->string('back_cover_accent', 7)->default('#C4A1FF');
            $table->string('back_cover_button', 7)->default('#F9F6FC');
            $table->string('back_cover_button_text', 7)->default('#211629');
        });
    }

    public function down(): void
    {
        Schema::table('store_settings', fn (Blueprint $table) => $table->dropColumn([
            'business_hours','location_label','location_visibility','latitude','longitude','map_enabled',
            'back_cover_background','back_cover_text','back_cover_muted','back_cover_accent','back_cover_button','back_cover_button_text',
        ]));
    }
};
