<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alert_mail_recipients', function (Blueprint $table) {
            // Which period the alert report covers: null = since previous send, 24h, today, yesterday, Nd (last N days), custom.
            $table->string('report_period', 20)->nullable()->after('report_days');
            $table->string('report_from', 5)->nullable()->after('report_period'); // custom window start, HH:MM IST
            $table->string('report_to', 5)->nullable()->after('report_from');     // custom window end, HH:MM IST
        });

        // Keep existing "data of last N days" settings.
        DB::table('alert_mail_recipients')->whereNotNull('report_days')->update([
            'report_period' => DB::raw("CONCAT(report_days, 'd')"),
        ]);
    }

    public function down(): void
    {
        Schema::table('alert_mail_recipients', function (Blueprint $table) {
            $table->dropColumn(['report_period', 'report_from', 'report_to']);
        });
    }
};
