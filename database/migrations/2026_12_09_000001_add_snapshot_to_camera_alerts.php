<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('camera_alerts', function (Blueprint $table) {
            // Remote http(s) URL, or a path on the local disk under camera-alerts/ for base64 snapshots.
            $table->string('snapshot')->nullable()->after('confidence');
        });
    }

    public function down(): void
    {
        Schema::table('camera_alerts', function (Blueprint $table) {
            $table->dropColumn('snapshot');
        });
    }
};
