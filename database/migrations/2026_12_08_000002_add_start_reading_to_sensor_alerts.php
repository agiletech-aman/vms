<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sensor_alerts', function (Blueprint $table) {
            $table->decimal('start_reading', 12, 2)->nullable()->after('start_time'); // reading that opened the alert
        });

        // Existing alerts: the opening reading is known only where max / last reading was taken at start_time.
        DB::table('sensor_alerts')->whereNull('start_reading')->whereColumn('max_reading_at', 'start_time')
            ->update(['start_reading' => DB::raw('max_reading')]);
        DB::table('sensor_alerts')->whereNull('start_reading')->whereColumn('last_reading_at', 'start_time')
            ->update(['start_reading' => DB::raw('last_reading')]);
    }

    public function down(): void
    {
        Schema::table('sensor_alerts', function (Blueprint $table) {
            $table->dropColumn('start_reading');
        });
    }
};
