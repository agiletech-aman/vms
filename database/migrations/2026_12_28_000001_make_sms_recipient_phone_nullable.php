<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Warehouse / Regional Manager SMS recipients may have no number of their own:
 * then the SMS goes to the mobile numbers saved on the matching manager user accounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_recipients', function (Blueprint $table) {
            $table->string('phone', 10)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sms_recipients', function (Blueprint $table) {
            $table->string('phone', 10)->nullable(false)->change();
        });
    }
};
