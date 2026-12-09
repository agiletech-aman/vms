<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every severe/critical reading applied to an alert, for its trend graph.
        Schema::create('sensor_alert_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_id')->constrained('sensor_alerts')->cascadeOnDelete();
            $table->decimal('value', 12, 2);
            $table->string('level', 20);
            $table->timestamp('read_at');

            $table->unique(['alert_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sensor_alert_readings');
    }
};
