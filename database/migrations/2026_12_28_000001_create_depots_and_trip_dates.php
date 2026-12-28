<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Government depots: staff logins, trips without a fixed bus, and seasonal or picked-date trips. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('depots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operator_id')->constrained('operators')->cascadeOnDelete();
            $table->foreignId('station_id')->constrained('stations')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('code', 10)->nullable(); // TVM, PKD...
            $table->string('phone', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['operator_id', 'name']);
        });

        // The depot this user works at. Set only from the admin panel; never together with operator_id.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('depot_id')->nullable()->after('operator_id')->constrained('depots')->nullOnDelete();
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->unsignedBigInteger('bus_id')->nullable()->change(); // a depot trip has no fixed bus
            $table->foreignId('depot_id')->nullable()->after('bus_id')->constrained('depots')->nullOnDelete();
            $table->string('service_type', 30)->nullable()->after('route_id');
            // Both empty = all year. A trip on picked dates holds its first and last date here.
            $table->date('starts_on')->nullable()->after('days_of_week');
            $table->date('ends_on')->nullable()->after('starts_on');
            $table->string('season', 50)->nullable()->after('ends_on');

            $table->index('ends_on');
        });

        Schema::create('trip_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->date('date');
            $table->boolean('runs'); // true = runs on this date, false = does not
            $table->timestamps();

            $table->unique(['trip_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_dates');

        // bus_id stays nullable: trips without a bus would make the old rule fail.
        Schema::table('trips', function (Blueprint $table) {
            $table->dropConstrainedForeignId('depot_id');
            $table->dropIndex(['ends_on']);
            $table->dropColumn(['service_type', 'starts_on', 'ends_on', 'season']);
        });

        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('depot_id'));
        Schema::dropIfExists('depots');
    }
};
