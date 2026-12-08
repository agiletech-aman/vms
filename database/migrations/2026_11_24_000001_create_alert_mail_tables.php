<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Single row: the sender account alert mails go out from.
        Schema::create('alert_mail_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->string('host')->nullable();
            $table->unsignedSmallInteger('port')->default(587);
            $table->string('encryption', 10)->nullable(); // tls|ssl|null
            $table->string('username')->nullable();
            $table->text('password')->nullable();         // encrypted
            $table->string('from_address')->nullable();
            $table->string('from_name')->nullable();
            $table->timestamps();
        });

        // Who receives which alerts.
        Schema::create('alert_mail_recipients', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email');
            $table->boolean('gas')->default(true);     // CO2/PH3 severe + critical
            $table->boolean('camera')->default(true);  // fire / smoke / rodent
            $table->boolean('face')->default(true);    // unknown face
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_mail_recipients');
        Schema::dropIfExists('alert_mail_settings');
    }
};
