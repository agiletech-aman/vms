<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alert_mail_recipients', function (Blueprint $table) {
            // all = every warehouse's data (admin); warehouse = only the warehouses in warehouse_ids.
            $table->string('scope', 20)->default('all')->after('email');
            $table->json('warehouse_ids')->nullable()->after('scope'); // ids of the `warehouses` table
        });
    }

    public function down(): void
    {
        Schema::table('alert_mail_recipients', function (Blueprint $table) {
            $table->dropColumn(['scope', 'warehouse_ids']);
        });
    }
};
