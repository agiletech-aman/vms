<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Scheduled reports on dates of the month (e.g. 7, 14, 21, 28). Empty = the week days rule. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('alert_mail_recipients', 'month_dates')) {
            Schema::table('alert_mail_recipients', fn (Blueprint $t) => $t->json('month_dates')->nullable()->after('days'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('alert_mail_recipients', 'month_dates')) {
            Schema::table('alert_mail_recipients', fn (Blueprint $t) => $t->dropColumn('month_dates'));
        }
    }
};
