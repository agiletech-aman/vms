<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('warehouse_id_maps', function (Blueprint $table) {
            $table->unsignedInteger('nms_id')->primary();
            $table->unsignedInteger('frs_id')->nullable();
            $table->string('frs_region_id')->nullable();
            $table->string('location_id')->nullable();
            $table->string('state_id')->nullable();
            $table->string('region_frs_id')->nullable();
            $table->string('warehouse_name')->nullable();
            $table->string('region_name')->nullable();
            $table->string('manager_email')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('warehouse_id_maps');
    }
};
