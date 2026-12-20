<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('sales_channel', 30)->default('catalog')->after('availability');
            $table->string('external_purchase_url', 2048)->nullable()->after('sales_channel');
            $table->string('external_button_label', 80)->nullable()->after('external_purchase_url');
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->string('plan_code', 30);
            $table->string('feature_code', 80);
            $table->boolean('enabled')->default(false);
            $table->unsignedInteger('numeric_limit')->nullable();
            $table->timestamps();
            $table->unique(['plan_code', 'feature_code']);
            $table->foreign('plan_code')->references('code')->on('plan_definitions')->cascadeOnDelete();
        });

        $now = now();
        DB::table('plan_features')->insert([
            ['plan_code'=>'free','feature_code'=>'shopee_links','enabled'=>false,'created_at'=>$now,'updated_at'=>$now],
            ['plan_code'=>'free','feature_code'=>'public_location_map','enabled'=>false,'created_at'=>$now,'updated_at'=>$now],
            ['plan_code'=>'free','feature_code'=>'custom_domains','enabled'=>false,'created_at'=>$now,'updated_at'=>$now],
            ['plan_code'=>'starter','feature_code'=>'shopee_links','enabled'=>true,'created_at'=>$now,'updated_at'=>$now],
            ['plan_code'=>'starter','feature_code'=>'public_location_map','enabled'=>true,'created_at'=>$now,'updated_at'=>$now],
            ['plan_code'=>'starter','feature_code'=>'custom_domains','enabled'=>true,'created_at'=>$now,'updated_at'=>$now],
        ]);

        DB::table('plan_definitions')->where('code', 'free')->update(['custom_domains_enabled'=>false]);
        DB::table('platform_settings')->updateOrInsert(['key'=>'free_domain_limit'], ['value'=>'0','updated_at'=>$now,'created_at'=>$now]);
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_features');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['sales_channel','external_purchase_url','external_button_label']));
        DB::table('plan_definitions')->where('code', 'free')->update(['custom_domains_enabled'=>true]);
        DB::table('platform_settings')->where('key','free_domain_limit')->update(['value'=>'1','updated_at'=>now()]);
    }
};
