<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('affiliate_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('terms_version', 30);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('accepted_at');
            $table->timestamps();
            $table->index(['store_id','terms_version']);
        });
        Schema::create('creative_service_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('service', 40);
            $table->text('brief');
            $table->unsignedInteger('item_count');
            $table->string('status', 32)->default('requested');
            $table->text('quote_scope')->nullable();
            $table->unsignedInteger('quote_amount_centavos')->nullable();
            $table->unsignedSmallInteger('included_revisions')->nullable();
            $table->date('estimated_delivery')->nullable();
            $table->timestamp('quoted_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('payment_confirmed_at')->nullable();
            $table->timestamps();
        });
        $now=now();
        foreach ([
            ['marketplace-affiliate','Third-Party Marketplace and Affiliate Services Addendum','Separate acceptance required before publishing Shopee links',"ShineKatalog is an independent catalog software provider, not Shopee or an authorized Shopee partner. The store owner must maintain their own approved affiliate account, ensure this storefront is eligible affiliate media, provide their own valid links, and comply with current marketplace rules. ShineKatalog does not guarantee attribution, approved sales, commissions or payouts.\n\nThe owner must not use automated or artificial traffic, self-purchases to generate commissions, cookie dropping, forced redirects, misleading advertisements, unauthorized brand use, scraping, spam or stolen product content. The owner confirms they have permission to use uploaded text, photos, trademarks and likenesses, and must promptly correct inaccurate product claims.\n\nShineKatalog may investigate complaints, disable links, remove content and suspend affiliate functionality where reasonably necessary. The owner remains responsible for their listings, third-party program obligations, applicable taxes and claims arising from their own content or conduct, subject to applicable law. Purchases and fulfillment take place on the marketplace under its and the seller's terms. Material revisions require renewed acceptance."],
            ['image-standards','Product Image Standards','Photo quality, rights and upload rules',"Upload only images you own or are authorized to use, including any depicted people or brands. Use clear, accurate product photos without misleading edits. For best results, use a well-lit image around 1600 × 1600 pixels with the entire product visible and room around its edges.\n\nJPG, PNG and WebP files up to 6 MB are accepted. Product images must be at least 600 × 600 pixels. ShineKatalog may rotate, resize and re-encode uploads, remove source metadata and reject corrupted or unsafe files. The upload must not contain unlawful, infringing or deceptive content."],
            ['creative-services','Optional Creative Services Terms','A written quote and owner approval are required before paid work',"Photo editing, background cleanup, product entry and catalog design are optional services for Free and Starter owners. Submitting a request does not order paid work. ShineKatalog will provide a written quote stating scope, deliverables, included revisions, amount, payment instructions and estimated delivery. Work begins only after the owner accepts that quote and payment is independently verified.\n\nThe owner must supply authorized materials and accurate instructions. The accepted quote governs additional work, cancellation, refund treatment and final-file usage. Subscription benefits and optional creative services are billed separately. ShineKatalog does not promise sales, affiliate commissions or marketplace approval as a result of creative work."],
            ['affiliate-privacy','Affiliate and Creative Service Privacy Notice','Additional information about affiliate consent and service requests',"For affiliate-specific acceptance, ShineKatalog records the store and user IDs, document version, time, IP address and browser user agent to document the owner's decision and help investigate misuse. Authorized staff may access these records for support, enforcement and legal compliance. We do not use these records to claim Shopee sales or commissions.\n\nWhen an owner requests professional help, the service brief, quoted scope, price, decision and payment-confirmation status are stored so the team can prepare and fulfill the agreed work. Only provide product materials you are authorized to share; do not submit passwords, payment card numbers or sensitive customer details. Contact platform support to ask about access, correction or deletion, subject to legitimate recordkeeping obligations."],
        ] as [$slug,$title,$summary,$content]) {
            DB::table('legal_documents')->insert(['slug'=>$slug,'title'=>$title,'version'=>'2026-09-28','summary'=>$summary,'content'=>$content,'effective_at'=>$now,'is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
        }
    }
    public function down(): void {
        DB::table('legal_documents')->whereIn('slug',['marketplace-affiliate','image-standards','creative-services','affiliate-privacy'])->where('version','2026-09-28')->delete();
        Schema::dropIfExists('creative_service_requests');
        Schema::dropIfExists('affiliate_acceptances');
    }
};
