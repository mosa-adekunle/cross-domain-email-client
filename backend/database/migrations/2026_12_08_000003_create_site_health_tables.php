<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Site health polling: one row per check, plus one alert state row per domain
// so a site that stays down gets a single alert and a single recovery email.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_health_checks', function (Blueprint $table): void {
            $table->id();
            $table->string('domain', 253);
            $table->string('url', 500);
            $table->string('status', 16); // up, slow, down
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('response_ms')->nullable();
            $table->string('error', 300)->nullable();
            $table->timestampTz('checked_at');
            $table->index(['domain', 'checked_at']);
            $table->index('checked_at');
        });

        Schema::create('site_health_states', function (Blueprint $table): void {
            $table->string('domain', 253)->primary();
            $table->string('status', 16);
            $table->unsignedInteger('bad_streak')->default(0);
            $table->timestampTz('status_since');
            $table->string('alerted_status', 16)->nullable();
            $table->timestampTz('alerted_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_health_states');
        Schema::dropIfExists('site_health_checks');
    }
};
