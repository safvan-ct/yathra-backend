<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - suggestions.admin_id stores the reviewing STAFF id, but its foreign key pointed at users.
 * - user_rewards.activity_type could not hold "update" (RewardActivityType::Update).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suggestions', function (Blueprint $table) {
            $table->dropForeign(['admin_id']);
        });

        DB::table('suggestions')
            ->whereNotNull('admin_id')
            ->whereNotIn('admin_id', DB::table('staffs')->select('id'))
            ->update(['admin_id' => null]);

        Schema::table('suggestions', function (Blueprint $table) {
            $table->foreign('admin_id')->references('id')->on('staffs')->nullOnDelete();
        });

        Schema::table('user_rewards', function (Blueprint $table) {
            $table->string('activity_type', 20)->change();
        });
    }

    public function down(): void
    {
        Schema::table('suggestions', function (Blueprint $table) {
            $table->dropForeign(['admin_id']);
        });

        DB::table('suggestions')
            ->whereNotNull('admin_id')
            ->whereNotIn('admin_id', DB::table('users')->select('id'))
            ->update(['admin_id' => null]);

        Schema::table('suggestions', function (Blueprint $table) {
            $table->foreign('admin_id')->references('id')->on('users')->nullOnDelete();
        });

        DB::table('user_rewards')->whereNotIn('activity_type', ['new_entry', 'verification'])->update(['activity_type' => 'new_entry']);

        Schema::table('user_rewards', function (Blueprint $table) {
            $table->enum('activity_type', ['new_entry', 'verification'])->change();
        });
    }
};
