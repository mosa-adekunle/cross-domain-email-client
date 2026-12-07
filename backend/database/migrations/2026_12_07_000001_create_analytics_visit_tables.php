<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Privacy-minimal visit journeys. No raw IP address, cookie or account
// identifier is stored: visitor_hash is a salted SHA-256 that rotates daily,
// so the same person cannot be followed from one day to the next.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_visits', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('domain', 253);
            // Random per-tab id created by the tracker (sessionStorage only).
            $table->uuid('client_visit_id');
            $table->char('visitor_hash', 64);
            $table->timestampTz('started_at');
            $table->timestampTz('last_seen_at');
            // Set when the browser reports the visitor left; null while active
            // or when the final beacon never arrived (then last_seen_at is used).
            $table->timestampTz('ended_at')->nullable();
            $table->string('entry_path', 512);
            $table->string('exit_path', 512);
            $table->unsignedInteger('page_count')->default(0);
            $table->string('referrer_host', 253)->nullable();
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 100)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('device', 16)->nullable();
            $table->string('browser', 32)->nullable();
            $table->string('os', 32)->nullable();
            $table->timestampsTz();
            $table->unique(['domain', 'client_visit_id']);
            $table->index(['domain', 'started_at']);
        });

        Schema::create('analytics_page_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visit_id')->constrained('analytics_visits')->cascadeOnDelete();
            $table->unsignedInteger('sequence');
            $table->string('path', 512);
            $table->string('title', 200)->nullable();
            $table->timestampTz('viewed_at');
            $table->timestampTz('left_at')->nullable();
            $table->unsignedInteger('engaged_seconds')->default(0);
            $table->unique(['visit_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_page_views');
        Schema::dropIfExists('analytics_visits');
    }
};
