<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_id_maps', function (Blueprint $table) {
            $table->string('lynk_id')->nullable()->after('frs_id');
        });
    }

    public function down(): void
    {
        Schema::table('warehouse_id_maps', function (Blueprint $table) {
            $table->dropColumn('lynk_id');
        });
    }
};