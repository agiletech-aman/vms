<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alert_mail_recipients', function (Blueprint $table) {
            // Escalation report: alerts still open 24 hours after they started. Off for existing recipients.
            $table->boolean('escalation')->default(false)->after('report');
        });
    }

    public function down(): void
    {
        Schema::table('alert_mail_recipients', function (Blueprint $table) {
            $table->dropColumn('escalation');
        });
    }
};
