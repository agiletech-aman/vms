<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alert_mail_settings', function (Blueprint $table) {
            $table->json('report_times')->nullable()->after('from_name');   // ["10:00","15:00"] IST
            $table->json('offline_times')->nullable()->after('report_times'); // ["10:00"] IST
            $table->json('offline_types')->nullable()->after('offline_times'); // ["NVR","Embedded PC","BTS","Workstation"]
        });

        Schema::table('alert_mail_recipients', function (Blueprint $table) {
            $table->boolean('offline')->default(true)->after('face'); // device offline report
        });

        // Keep the current behaviour for an existing install.
        DB::table('alert_mail_settings')->update([
            'report_times'  => json_encode(['10:00', '15:00']),
            'offline_times' => json_encode(['10:00']),
            'offline_types' => json_encode(['NVR', 'Embedded PC', 'BTS', 'Workstation']),
        ]);
    }

    public function down(): void
    {
        Schema::table('alert_mail_settings', function (Blueprint $table) {
            $table->dropColumn(['report_times', 'offline_times', 'offline_types']);
        });
        Schema::table('alert_mail_recipients', function (Blueprint $table) {
            $table->dropColumn('offline');
        });
    }
};
