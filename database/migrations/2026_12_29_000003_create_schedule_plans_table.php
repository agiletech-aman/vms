<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Schedule page: the planned messages ("what should go"), edited on the page itself.
 * What actually goes is read live from the Mail / SMS settings (/alert-mails/actual).
 * New permission manage_schedule_plan, given to nobody (tick it on Roles & Permissions).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_plans', function (Blueprint $table) {
            $table->id();
            $table->string('who', 150);
            $table->string('contact', 190)->nullable();
            $table->string('role', 60)->nullable();
            $table->string('place', 255)->nullable();
            $table->string('kind', 20)->default('Instant');   // Instant | Scheduled
            $table->string('when_text', 150)->nullable();
            $table->string('time_text', 150)->nullable();
            $table->text('data')->nullable();                  // one item per line
            $table->string('period', 150)->nullable();
            $table->string('channel', 10)->default('mail');    // mail | sms | both
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        $perms = config('permission.table_names.permissions', 'permissions');
        if (!DB::table($perms)->where('name', 'manage_schedule_plan')->where('guard_name', 'web')->exists()) {
            DB::table($perms)->insert(['name' => 'manage_schedule_plan', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_plans');
        DB::table(config('permission.table_names.permissions', 'permissions'))->where('name', 'manage_schedule_plan')->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
