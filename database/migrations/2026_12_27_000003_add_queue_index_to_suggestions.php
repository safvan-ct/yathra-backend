<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Suggestion Hub queue filters by status (+ type) and orders by created_at, id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suggestions', function (Blueprint $table) {
            $table->index(['status', 'proposed_for', 'created_at'], 'suggestions_queue_index');
            $table->index(['status', 'created_at'], 'suggestions_status_created_index');
        });
    }

    public function down(): void
    {
        Schema::table('suggestions', function (Blueprint $table) {
            $table->dropIndex('suggestions_queue_index');
            $table->dropIndex('suggestions_status_created_index');
        });
    }
};
