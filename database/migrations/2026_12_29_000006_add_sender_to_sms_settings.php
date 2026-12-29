<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SMS sender details edited on the SMS page (Sender ID, PE ID, TM ID, DLT template ids). Empty = .env value. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('sms_settings', 'sender')) {
            Schema::table('sms_settings', fn (Blueprint $t) => $t->json('sender')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sms_settings', 'sender')) {
            Schema::table('sms_settings', fn (Blueprint $t) => $t->dropColumn('sender'));
        }
    }
};
