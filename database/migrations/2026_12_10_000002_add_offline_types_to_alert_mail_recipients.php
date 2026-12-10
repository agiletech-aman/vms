<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alert_mail_recipients', function (Blueprint $table) {
            // Device types this recipient gets in the offline mail; null = every type (older rows).
            $table->json('offline_types')->nullable()->after('offline');
        });
    }

    public function down(): void
    {
        Schema::table('alert_mail_recipients', function (Blueprint $table) {
            $table->dropColumn('offline_types');
        });
    }
};
