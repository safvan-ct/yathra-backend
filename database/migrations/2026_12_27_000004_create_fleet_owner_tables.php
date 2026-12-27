<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bus owner app (yathra-fleat): owner link, crew and one-day replacement buses. */
return new class extends Migration
{
    public function up(): void
    {
        // The operator this user owns. Set only from the admin panel.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('operator_id')->nullable()->after('is_active')->constrained('operators')->nullOnDelete();
        });

        Schema::create('crew_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operator_id')->constrained('operators')->cascadeOnDelete();
            $table->foreignId('bus_id')->nullable()->constrained('buses')->nullOnDelete();
            $table->string('name', 100);
            $table->string('phone', 20)->nullable();
            $table->string('role', 20); // Driver, Conductor, Cleaner
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['operator_id', 'role']);
        });

        Schema::create('trip_substitutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignId('substitute_bus_id')->constrained('buses')->cascadeOnDelete();
            $table->date('date');
            $table->string('reason', 50);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['trip_id', 'date']);
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_substitutions');
        Schema::dropIfExists('crew_members');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('operator_id');
        });
    }
};
