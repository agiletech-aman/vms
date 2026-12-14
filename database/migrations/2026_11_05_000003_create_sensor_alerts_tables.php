<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sensor_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('sensor_device_id', 100);
            // Equals sensor_device_id until closed, then null: the unique index
            // allows only one non-closed alert per sensor, on any database.
            $table->string('open_key', 100)->nullable()->unique();
            $table->string('device_type', 10);    // co2|ph3
            $table->string('level', 20);          // severe|critical
            $table->string('warehouse_code', 20);
            $table->string('warehouse_name')->nullable();
            $table->unsignedInteger('nms_id')->nullable();
            $table->string('device_label')->nullable();
            $table->timestamp('start_time')->nullable();
            $table->decimal('max_reading', 12, 2);
            $table->timestamp('max_reading_at')->nullable();
            $table->decimal('last_reading', 12, 2);
            $table->timestamp('last_reading_at')->nullable();
            $table->string('status', 20)->default('open'); // open|action_taken|closed
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete(); // null = reading returned to normal
            $table->timestamps();

            $table->index(['warehouse_code', 'device_type', 'status']);
            $table->index(['sensor_device_id', 'closed_at']);
        });

        Schema::create('alert_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_id')->constrained('sensor_alerts')->cascadeOnDelete();
            $table->json('action_codes');
            $table->text('remarks')->nullable();
            $table->timestamp('start_time')->nullable();
            $table->decimal('max_reading', 12, 2);
            $table->timestamp('max_reading_at')->nullable();
            $table->decimal('current_reading', 12, 2);
            $table->foreignId('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // How far each severity feed has been read. A level with no row has
        // never synced: its first run records "now" and imports no history.
        Schema::create('sensor_alert_sync_cursors', function (Blueprint $table) {
            $table->string('type', 20)->primary();
            $table->timestamp('last_seen_at')->nullable();
            $table->json('seen');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sensor_alert_sync_cursors');
        Schema::dropIfExists('alert_actions');
        Schema::dropIfExists('sensor_alerts');
    }
};
