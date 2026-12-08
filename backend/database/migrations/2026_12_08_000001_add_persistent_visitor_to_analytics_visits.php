<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// visitor_id: pseudonymous, persistent (no daily reset, owner decision 2026-12-08).
// HMAC-SHA256 of domain + IP + user agent with a fixed server secret; the IP is
// never stored. is_owner: visit came from a browser the owner tagged as theirs.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('analytics_visits', function (Blueprint $table): void {
            $table->char('visitor_id', 64)->nullable()->after('visitor_hash');
            $table->boolean('is_owner')->default(false)->after('visitor_id');
            $table->index(['domain', 'visitor_id']);
        });
    }

    public function down(): void
    {
        Schema::table('analytics_visits', function (Blueprint $table): void {
            $table->dropIndex(['domain', 'visitor_id']);
            $table->dropColumn(['visitor_id', 'is_owner']);
        });
    }
};
