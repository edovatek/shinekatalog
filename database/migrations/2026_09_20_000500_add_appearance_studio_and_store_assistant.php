<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach ([
            'nav_text_color' => '#17131F',
            'button_color' => '#17131F',
            'button_text_color' => '#FFFFFF',
            'button_hover_color' => '#6D28D9',
            'section_color' => '#FFFFFF',
            'theme_preset' => 'custom',
        ] as $column => $default) {
            if (! Schema::hasColumn('store_settings', $column)) {
                Schema::table('store_settings', fn (Blueprint $table) => $table->string($column, $column === 'theme_preset' ? 30 : 7)->default($default));
            }
        }

        if (! Schema::hasColumn('plan_definitions', 'assistant_enabled')) {
            Schema::table('plan_definitions', fn (Blueprint $table) => $table->boolean('assistant_enabled')->default(false));
        }
        DB::table('plan_definitions')->where('code', 'free')->update(['assistant_enabled' => false]);
        DB::table('plan_definitions')->where('code', 'starter')->update(['assistant_enabled' => true]);

        if (! Schema::hasTable('chat_settings')) {
            Schema::create('chat_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->unique()->constrained()->cascadeOnDelete();
                $table->boolean('enabled')->default(true);
                $table->string('greeting', 240)->default('Hi! How can I help you with our products today?');
                $table->string('fallback_message', 500)->default("I don't have that detail yet. You can send the store owner a product inquiry for a confirmed answer.");
                $table->text('payment_instructions')->nullable();
                $table->text('delivery_instructions')->nullable();
                $table->string('messenger_url', 500)->nullable();
                $table->string('whatsapp_number', 50)->nullable();
                $table->unsignedSmallInteger('history_days')->default(30);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('store_faqs')) {
            Schema::create('store_faqs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->string('question', 300);
                $table->text('answer');
                $table->string('keywords', 500)->nullable();
                $table->unsignedSmallInteger('position')->default(0);
                $table->boolean('active')->default(true);
                $table->timestamps();
                $table->index(['store_id', 'active', 'position']);
            });
        }

        if (! Schema::hasTable('chat_sessions')) {
            Schema::create('chat_sessions', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->string('visitor_hash', 64);
                $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
                $table->string('status', 20)->default('active');
                $table->string('last_intent', 40)->nullable();
                $table->dateTime('last_message_at')->nullable();
                $table->timestamps();
                $table->index(['store_id', 'last_message_at']);
                $table->index(['store_id', 'visitor_hash']);
            });
        }

        if (! Schema::hasTable('chat_messages')) {
            Schema::create('chat_messages', function (Blueprint $table) {
                $table->id();
                $table->uuid('session_id');
                $table->string('sender', 20);
                $table->string('intent', 40)->nullable();
                $table->text('message');
                $table->boolean('resolved')->default(true);
                $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
                $table->timestamps();
                $table->foreign('session_id')->references('id')->on('chat_sessions')->cascadeOnDelete();
                $table->index(['session_id', 'created_at']);
                $table->index(['resolved', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_sessions');
        Schema::dropIfExists('store_faqs');
        Schema::dropIfExists('chat_settings');
        if (Schema::hasColumn('plan_definitions', 'assistant_enabled')) {
            Schema::table('plan_definitions', fn (Blueprint $table) => $table->dropColumn('assistant_enabled'));
        }
        foreach (['nav_text_color','button_color','button_text_color','button_hover_color','section_color','theme_preset'] as $column) {
            if (Schema::hasColumn('store_settings', $column)) {
                Schema::table('store_settings', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
