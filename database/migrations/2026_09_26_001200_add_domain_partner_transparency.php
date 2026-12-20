<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('partner_referral_clicks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
            $table->string('partner', 40)->index();
            $table->string('visitor_hash', 64)->nullable()->index();
            $table->timestamp('clicked_at')->useCurrent()->index();
        });
        Schema::table('custom_domains', function (Blueprint $table) {
            $table->timestamp('ownership_confirmed_at')->nullable()->after('status');
            $table->foreignId('ownership_confirmed_by')->nullable()->after('ownership_confirmed_at')->constrained('users')->nullOnDelete();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('terms_version', 30)->nullable();
            $table->string('privacy_version', 30)->nullable();
            $table->timestamp('legal_accepted_at')->nullable();
            $table->string('legal_acceptance_ip', 45)->nullable();
        });
        DB::table('platform_settings')->insert([
            ['key'=>'affiliate_enabled','value'=>'0','created_at'=>now(),'updated_at'=>now()],
            ['key'=>'hostinger_affiliate_url','value'=>'','created_at'=>now(),'updated_at'=>now()],
            ['key'=>'bluehost_affiliate_url','value'=>'','created_at'=>now(),'updated_at'=>now()],
            ['key'=>'affiliate_disclosure','value'=>'Partner links — ShineKatalog may earn a commission at no additional cost to you. You are free to use any domain registrar.','created_at'=>now(),'updated_at'=>now()],
            ['key'=>'domain_setup_fee','value'=>'0','created_at'=>now(),'updated_at'=>now()],
            ['key'=>'free_domain_limit','value'=>'1','created_at'=>now(),'updated_at'=>now()],
            ['key'=>'starter_domain_limit','value'=>'3','created_at'=>now(),'updated_at'=>now()],
        ]);
        DB::table('plan_definitions')->where('code','free')->update(['custom_domains_enabled'=>true]);
    }
    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['terms_version','privacy_version','legal_accepted_at','legal_acceptance_ip']));
        Schema::table('custom_domains', fn (Blueprint $table) => $table->dropConstrainedForeignId('ownership_confirmed_by'));
        Schema::table('custom_domains', fn (Blueprint $table) => $table->dropColumn('ownership_confirmed_at'));
        Schema::dropIfExists('partner_referral_clicks');
        Schema::dropIfExists('platform_settings');
    }
};
