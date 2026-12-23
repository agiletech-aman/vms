<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SMS: which SMS types each recipient gets, and page-editable send hours per instant type. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_recipients', function (Blueprint $table) {
            // fire | smoke | rodent | device_offline | unknown_face | frs_report; null = all
            $table->json('sms_types')->nullable()->after('sms_report');
        });

        Schema::create('sms_settings', function (Blueprint $table) {
            $table->id();
            $table->json('windows')->nullable(); // type => ["HH:MM", "HH:MM"] IST; equal times = all day
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_settings');
        Schema::table('sms_recipients', fn (Blueprint $table) => $table->dropColumn('sms_types'));
    }
};
