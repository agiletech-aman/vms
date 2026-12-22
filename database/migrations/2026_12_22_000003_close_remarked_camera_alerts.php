<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** A WO remark now closes a camera alert: close the ones remarked before this rule. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('camera_alerts')
            ->whereNotNull('remark')
            ->where('status', '!=', 'Closed')
            ->update([
                'status'    => 'Closed',
                'closed_by' => DB::raw('remark_by'),
                'closed_at' => DB::raw('remark_at'),
            ]);
    }

    public function down(): void
    {
        // Not reversible: earlier status (Acknowledged) is not kept.
    }
};
