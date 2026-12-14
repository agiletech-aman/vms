<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alert_mail_recipients', function (Blueprint $table) {
            // Own schedule per recipient; null = the default from the Alert Mail schedule.
            $table->json('days')->nullable()->after('active');            // ISO weekdays 1 (Mon) .. 7 (Sun)
            $table->json('report_times')->nullable()->after('days');      // "HH:MM" IST
            $table->json('offline_times')->nullable()->after('report_times');
        });
    }

    public function down(): void
    {
        Schema::table('alert_mail_recipients', function (Blueprint $table) {
            $table->dropColumn(['days', 'report_times', 'offline_times']);
        });
    }
};
