<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alert_mail_recipients', function (Blueprint $table) {
            // The same e-mail may be added more than once, each row with its own schedule and data.
            $table->dropUnique(['email']);
            $table->index('email');
        });
    }

    public function down(): void
    {
        // Fails while the same e-mail is in more than one row: remove the extra rows first.
        Schema::table('alert_mail_recipients', function (Blueprint $table) {
            $table->dropIndex(['email']);
            $table->unique('email');
        });
    }
};
