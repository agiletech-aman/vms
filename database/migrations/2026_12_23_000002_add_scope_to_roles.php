<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Where a role works: one warehouse, one region, or everything (null = all). Used by the user form. */
return new class extends Migration
{
    public function up(): void
    {
        $table = config('permission.table_names.roles', 'roles');
        if (!Schema::hasColumn($table, 'scope')) {
            Schema::table($table, fn (Blueprint $t) => $t->string('scope', 20)->nullable()->after('guard_name'));
        }
        DB::table($table)->where('name', 'warehouse_officer')->update(['scope' => 'warehouse']);
        DB::table($table)->where('name', 'region_officer')->update(['scope' => 'region']);
    }

    public function down(): void
    {
        Schema::table(config('permission.table_names.roles', 'roles'), fn (Blueprint $t) => $t->dropColumn('scope'));
    }
};
