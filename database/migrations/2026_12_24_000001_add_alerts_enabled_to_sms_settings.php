<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Automatic SMS on / off, switched on the SMS page (was SMS_ALERTS_ENABLED in .env). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_settings', function (Blueprint $table) {
            $table->boolean('alerts_enabled')->default(false)->after('windows');
            $table->unsignedBigInteger('alerts_changed_by')->nullable()->after('alerts_enabled');
            $table->timestamp('alerts_changed_at')->nullable()->after('alerts_changed_by');
        });
    }

    public function down(): void
    {
        Schema::table('sms_settings', fn (Blueprint $table) => $table->dropColumn(['alerts_enabled', 'alerts_changed_by', 'alerts_changed_at']));
    }
};
