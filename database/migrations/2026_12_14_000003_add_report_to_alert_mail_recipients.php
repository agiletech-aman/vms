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
            // Scheduled Excel alert report, separate from the instant alerts.
            $table->boolean('report')->default(true)->after('offline');
        });

        // Keep today's behaviour: the report went to anyone in the gas / camera / face groups.
        DB::table('alert_mail_recipients')->update([
            'report' => DB::raw('CASE WHEN gas = 1 OR camera = 1 OR face = 1 THEN 1 ELSE 0 END'),
        ]);
    }

    public function down(): void
    {
        Schema::table('alert_mail_recipients', function (Blueprint $table) {
            $table->dropColumn('report');
        });
    }
};
