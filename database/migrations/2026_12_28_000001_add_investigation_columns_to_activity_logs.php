<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Columns that make the audit log usable for investigations:
 * names kept at the time of the change (they survive deletes), where the change came from,
 * and one id per request/command so rows written together can be shown together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->string('actor_label', 191)->nullable()->after('actor_id');
            $table->string('subject_label', 191)->nullable()->after('model_id');
            $table->string('source', 20)->nullable()->after('subject_label');   // panel | app | fleet | staff_api | console | system
            $table->string('request_id', 36)->nullable()->after('source');
            $table->string('method', 10)->nullable()->after('request_id');
            $table->string('route', 191)->nullable()->after('method');           // route pattern or "artisan <command>"

            $table->index('created_at');
            $table->index('action');
            $table->index('source');
            $table->index('request_id');
        });
    }

    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
            $table->dropIndex(['action']);
            $table->dropIndex(['source']);
            $table->dropIndex(['request_id']);
            $table->dropColumn(['actor_label', 'subject_label', 'source', 'request_id', 'method', 'route']);
        });
    }
};
