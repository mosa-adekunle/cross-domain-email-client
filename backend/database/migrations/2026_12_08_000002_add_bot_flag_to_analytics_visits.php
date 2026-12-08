<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Bot visits are now recorded and flagged instead of dropped, so the portal can
// show Humans / Bots / All. bot_reason: crawler, headless, automation, script.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('analytics_visits', function (Blueprint $table): void {
            $table->boolean('is_bot')->default(false)->after('is_owner');
            $table->string('bot_reason', 32)->nullable()->after('is_bot');
            $table->index(['domain', 'is_bot', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::table('analytics_visits', function (Blueprint $table): void {
            $table->dropIndex(['domain', 'is_bot', 'started_at']);
            $table->dropColumn(['is_bot', 'bot_reason']);
        });
    }
};
