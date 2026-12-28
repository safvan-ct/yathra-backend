<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A KSRTC schedule: the trips one bus runs in a day. People manage schedules; passengers see the trips. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('depot_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('depot_id')->constrained('depots')->cascadeOnDelete();
            $table->foreignId('bus_id')->nullable()->constrained('buses')->nullOnDelete(); // the usual bus, if there is one
            $table->string('name', 60);
            $table->string('service_type', 30);
            $table->string('status', 20)->default('Active'); // Active, or Cancelled = stopped until changed back
            $table->json('days_of_week');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('season', 50)->nullable();
            $table->json('dates')->nullable();     // runs only on these dates
            $table->json('off_dates')->nullable(); // does not run on these dates
            $table->timestamps();
            $table->softDeletes();

            $table->index(['depot_id', 'name']);
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->foreignId('schedule_id')->nullable()->after('depot_id')->constrained('depot_schedules')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $table) => $table->dropConstrainedForeignId('schedule_id'));
        Schema::dropIfExists('depot_schedules');
    }
};
