<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bus owner app (yathra-fleat): one-day trip changes, papers, service log, collection and expenses. */
return new class extends Migration
{
    public function up(): void
    {
        // A trip that is cancelled or late on one date. The weekly trip is unchanged.
        Schema::create('trip_day_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->date('date');
            $table->string('status', 20); // Cancelled, Late
            $table->unsignedSmallInteger('delay_minutes')->default(0);
            $table->string('reason', 100)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['trip_id', 'date']);
            $table->index('date');
        });

        Schema::create('bus_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operator_id')->constrained('operators')->cascadeOnDelete();
            $table->foreignId('bus_id')->constrained('buses')->cascadeOnDelete();
            $table->date('date');
            $table->string('work', 150);
            $table->decimal('cost', 10, 2)->default(0);
            $table->string('note', 255)->nullable();
            $table->date('next_due_on')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['operator_id', 'date']);
        });

        Schema::create('fleet_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operator_id')->constrained('operators')->cascadeOnDelete();
            $table->foreignId('bus_id')->nullable()->constrained('buses')->nullOnDelete(); // empty = whole business
            $table->foreignId('bus_service_id')->nullable()->constrained('bus_services')->cascadeOnDelete(); // cost from the service log
            $table->date('date');
            $table->string('type', 10); // income, expense
            $table->string('category', 30);
            $table->decimal('amount', 10, 2);
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['operator_id', 'date']);
        });

        Schema::create('fleet_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operator_id')->constrained('operators')->cascadeOnDelete();
            $table->foreignId('bus_id')->nullable()->constrained('buses')->cascadeOnDelete();
            $table->foreignId('crew_member_id')->nullable()->constrained('crew_members')->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('number', 60)->nullable();
            $table->date('expires_on');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['operator_id', 'expires_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fleet_documents');
        Schema::dropIfExists('fleet_entries');
        Schema::dropIfExists('bus_services');
        Schema::dropIfExists('trip_day_statuses');
    }
};
