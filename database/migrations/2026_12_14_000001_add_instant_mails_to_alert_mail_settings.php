<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alert_mail_settings', function (Blueprint $table) {
            // Instant alert mails that are switched ON; null = all ON (current behaviour).
            $table->json('instant_mails')->nullable()->after('offline_types');
        });
    }

    public function down(): void
    {
        Schema::table('alert_mail_settings', function (Blueprint $table) {
            $table->dropColumn('instant_mails');
        });
    }
};
