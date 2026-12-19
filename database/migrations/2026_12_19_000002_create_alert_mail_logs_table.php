<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per alert e-mail sent (or failed): what, to whom, when.
        Schema::create('alert_mail_logs', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30)->index();       // report, offline, escalation, gas, camera, face, device, test
            $table->string('subject');
            $table->text('recipients');                // comma-separated e-mails
            $table->unsignedSmallInteger('recipient_count')->default(0);
            $table->string('status', 10)->index();     // sent / failed
            $table->text('error')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_mail_logs');
    }
};
