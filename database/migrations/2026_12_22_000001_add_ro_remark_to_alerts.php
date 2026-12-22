<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Region officer's own remark on camera and sensor alerts (one per alert, separate from the WO remark). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['camera_alerts', 'sensor_alerts'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->text('ro_remark')->nullable();
                $t->unsignedBigInteger('ro_remark_by')->nullable();
                $t->timestamp('ro_remark_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['camera_alerts', 'sensor_alerts'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn(['ro_remark', 'ro_remark_by', 'ro_remark_at']);
            });
        }
    }
};
