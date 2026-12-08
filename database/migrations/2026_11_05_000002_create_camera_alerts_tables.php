<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('camera_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);           // fire|smoke|rodent
            $table->string('warehouse_code', 20); // WH070, as sent by the detection feed
            $table->string('warehouse_name')->nullable();
            $table->string('device_key');         // camera identity, used to group repeat detections
            $table->string('device_label')->nullable();
            $table->decimal('confidence', 5, 2)->nullable();
            $table->unsignedInteger('occurrences')->default(1);
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('status', 20)->default('Pending'); // Pending|Acknowledged
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->text('remark')->nullable();
            $table->foreignId('remark_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('remark_at')->nullable();
            $table->timestamps();

            $table->index(['warehouse_code', 'type', 'status']);
            $table->index(['warehouse_code', 'type', 'device_key', 'status']);
        });

        // How far each detection type has been read. A type with no row has
        // never synced: its first run records "now" and imports no history.
        Schema::create('camera_alert_sync_cursors', function (Blueprint $table) {
            $table->string('type', 20)->primary();
            $table->timestamp('last_seen_at')->nullable();
            $table->json('seen');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('camera_alert_sync_cursors');
        Schema::dropIfExists('camera_alerts');
    }
};
