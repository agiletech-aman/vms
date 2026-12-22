<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** WO closes a camera alert after a WO or RO remark. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('camera_alerts', function (Blueprint $t) {
            $t->unsignedBigInteger('closed_by')->nullable();
            $t->timestamp('closed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('camera_alerts', function (Blueprint $t) {
            $t->dropColumn(['closed_by', 'closed_at']);
        });
    }
};
