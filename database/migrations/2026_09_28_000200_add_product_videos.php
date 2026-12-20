<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('product_videos',function(Blueprint $table){
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('disk',40)->default('public');
            $table->string('status',20)->default('processing');
            $table->string('source_path')->nullable();
            $table->string('path')->nullable();
            $table->string('poster_path')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('error',255)->nullable();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('product_videos'); }
};
