<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SMS module: recipients (warehouse / regional managers with a phone) and a log of every SMS. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_recipients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 10);
            $table->string('scope', 20)->default('warehouse'); // warehouse | region | all
            $table->json('warehouse_ids')->nullable();         // ids of the `warehouses` table
            $table->json('region_names')->nullable();
            $table->boolean('sms_instant')->default(true);     // unknown face, right away
            $table->boolean('sms_report')->default(true);      // FRS summary at the chosen times
            $table->json('days')->nullable();                  // ISO weekdays, null = every day
            $table->json('report_times')->nullable();          // "HH:MM" IST
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('sms_logs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);                        // test | manual | unknown_face | frs_report
            $table->foreignId('recipient_id')->nullable()->constrained('sms_recipients')->nullOnDelete();
            $table->string('phone', 10);
            $table->string('message', 160);
            $table->string('status', 10);                      // sent | failed | skipped
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('response', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['kind', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_logs');
        Schema::dropIfExists('sms_recipients');
    }
};
