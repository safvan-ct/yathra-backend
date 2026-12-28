<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Home depot of a Government bus (user's decision 2026-12-28). Optional: a bus of a private
 * operator, or one not yet allotted, has none. Set only from the admin panel (depot page).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buses', function (Blueprint $table) {
            $table->foreignId('depot_id')->nullable()->after('operator_id')->constrained('depots')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('buses', fn (Blueprint $table) => $table->dropConstrainedForeignId('depot_id'));
    }
};
