<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('legal_documents', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80);
            $table->string('title', 160);
            $table->string('version', 30);
            $table->text('summary');
            $table->longText('content');
            $table->timestamp('effective_at');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['slug','version']);
            $table->index(['slug','is_active']);
        });
        Schema::create('legal_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('terms_version', 30);
            $table->string('privacy_version', 30);
            $table->string('source', 40)->default('registration');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('accepted_at');
            $table->timestamps();
            $table->index(['user_id', 'accepted_at']);
        });
        Schema::table('stores', function (Blueprint $table) {
            $table->timestamp('merchant_certified_at')->nullable();
            $table->foreignId('merchant_certified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('merchant_terms_version', 30)->nullable();
        });
        Schema::table('store_settings', function (Blueprint $table) {
            $table->string('privacy_contact_email')->nullable();
            $table->unsignedSmallInteger('inquiry_retention_days')->default(365);
        });
        Schema::table('product_inquiries', function (Blueprint $table) {
            $table->timestamp('privacy_acknowledged_at')->nullable();
        });

        $version = '2026-09-26';
        $effective = now();
        $documents = [
            ['terms','Terms of Service','Rules for store owners using the ShineKatalog community beta.',"ShineKatalog provides tools for creating and publishing catalog websites. Store owners are responsible for their products, descriptions, prices, images, customer communications, taxes, permits, and compliance with applicable laws.\n\nYou must provide accurate account information, protect your credentials, and may not publish illegal, deceptive, infringing, unsafe, or abusive content. ShineKatalog may restrict content or accounts to protect users and the platform.\n\nThe beta service may change and may experience interruptions. Features are provided as available, without a guarantee of uninterrupted operation. Plan limits and paid features will be shown before purchase.\n\nYou retain ownership of your content and give ShineKatalog permission to host, process, resize, convert, display, and transmit it only as needed to operate the service.\n\nAffiliate recommendations are optional. ShineKatalog may earn a commission when you use a disclosed partner link, at no additional cost to you. You may use another registrar.\n\nThese terms do not replace professional legal, tax, or business advice."],
            ['privacy','Privacy Policy','How ShineKatalog handles account, storefront, inquiry, and technical data.',"ShineKatalog collects account details, store content, plan and payment records, support communications, and limited technical data needed to secure and operate the platform.\n\nPublic storefront content is visible to visitors. Customer inquiries are delivered to the store owner and stored for the store's configured retention period. Store owners act independently when responding to customers and must handle customer information lawfully.\n\nWe use service providers for infrastructure, email, payments, analytics, and security where required. We do not sell personal information. Affiliate click records may be measured using limited identifiers and are disclosed before a partner link is used.\n\nWe retain information only for operational, security, contractual, and legal needs. Users may request access, correction, export, or deletion, subject to lawful exceptions.\n\nContact the platform support address shown in the application for privacy requests."],
            ['merchant-terms','Merchant Publishing Certification','Store-owner promises required each time a storefront is published.',"By publishing, you confirm that you have authority to offer the listed products and use the uploaded content; product claims, prices, availability, and contact details are accurate; and your catalog follows applicable consumer, privacy, intellectual-property, and advertising rules.\n\nYou understand that ShineKatalog provides catalog software and is not the seller, merchant of record, or party to transactions between you and customers unless expressly stated otherwise. You are responsible for customer service, fulfillment, refunds, warranties, taxes, and required notices."],
            ['storefront-privacy','Storefront Privacy Notice','What happens when a visitor sends an inquiry through a ShineKatalog storefront.',"When you submit a product inquiry, your name, email address, selected product details, and message are shared with the store owner so they can respond. ShineKatalog processes and temporarily stores the inquiry to deliver the service and maintain security records.\n\nThe store owner controls their subsequent communication with you. Do not include passwords, payment-card details, government identifiers, or other sensitive information in your message.\n\nFor questions about a specific inquiry, contact the store using the privacy or contact address displayed on its storefront."],
            ['affiliate-disclosure','Affiliate Disclosure','How optional domain-partner links may support ShineKatalog.',"Some registrar recommendations are affiliate links. If you choose to buy through one, ShineKatalog may receive a commission at no extra cost to you. Partner status does not change the price shown by the registrar and does not guarantee suitability. You are always free to choose any registrar or hosting provider."],
            ['acceptable-use','Acceptable Use Policy','Content and conduct that are not permitted on the platform.',"Do not use ShineKatalog for unlawful goods, fraud, impersonation, malware, harassment, privacy violations, intellectual-property infringement, misleading claims, spam, or attempts to bypass plan, security, or access controls. We may remove content, suspend access, or preserve evidence when reasonably necessary to protect people, comply with law, or enforce platform rules."],
            ['beta-notice','Community Beta Notice','Important expectations while ShineKatalog is being tested.',"ShineKatalog is in community beta. Features, limits, templates, and data structures may change as the service improves. Keep independent copies of important catalog information. Report problems through the support channel and avoid relying on the beta as the only record for critical business operations."],
        ];
        foreach ($documents as [$slug,$title,$summary,$content]) {
            DB::table('legal_documents')->insert(['slug'=>$slug,'title'=>$title,'version'=>$version,'summary'=>$summary,'content'=>$content,'effective_at'=>$effective,'is_active'=>true,'created_at'=>$effective,'updated_at'=>$effective]);
        }
    }

    public function down(): void
    {
        Schema::table('product_inquiries', fn (Blueprint $table) => $table->dropColumn('privacy_acknowledged_at'));
        Schema::table('store_settings', fn (Blueprint $table) => $table->dropColumn(['privacy_contact_email','inquiry_retention_days']));
        Schema::table('stores', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merchant_certified_by');
            $table->dropColumn(['merchant_certified_at','merchant_terms_version']);
        });
        Schema::dropIfExists('legal_acceptances');
        Schema::dropIfExists('legal_documents');
    }
};
