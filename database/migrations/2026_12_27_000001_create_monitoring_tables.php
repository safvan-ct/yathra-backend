<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per API request. Stores the route pattern (e.g. api/v1/buses/{bus}),
        // never the query string or body, so no personal data lands here.
        Schema::create('api_request_logs', function (Blueprint $table) {
            $table->id();
            $table->string('method', 8);
            $table->string('route', 191);
            $table->unsignedSmallInteger('status');
            $table->unsignedInteger('duration_ms');
            $table->unsignedInteger('query_count')->default(0);
            $table->unsignedInteger('query_ms')->default(0);
            $table->unsignedInteger('memory_kb')->default(0);
            $table->string('actor_type', 10)->nullable(); // user | staff
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['route', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->index(['actor_type', 'actor_id', 'created_at']);
        });

        // Failed logins, lockouts, rate-limit hits, forbidden access, bad OTPs, bad app keys.
        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('identifier', 100)->nullable(); // masked phone / email
            $table->string('route', 191)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 191)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['type', 'created_at']);
            $table->index(['ip_address', 'created_at']);
        });

        // Queries slower than security.monitoring.slow_query_ms. Bindings are never stored.
        Schema::create('slow_queries', function (Blueprint $table) {
            $table->id();
            $table->text('sql');
            $table->string('sql_hash', 40);
            $table->unsignedInteger('duration_ms');
            $table->string('route', 191)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['sql_hash', 'created_at']);
        });

        Schema::table('otp_verifications', function (Blueprint $table) {
            $table->unsignedTinyInteger('attempts')->default(0)->after('otp');
        });
    }

    public function down(): void
    {
        Schema::table('otp_verifications', function (Blueprint $table) {
            $table->dropColumn('attempts');
        });

        Schema::dropIfExists('slow_queries');
        Schema::dropIfExists('security_events');
        Schema::dropIfExists('api_request_logs');
    }
};
