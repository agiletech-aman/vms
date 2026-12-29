<?php

use App\Models\SchedulePlan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Schedule page (plan only): rows from the CWC Alert Management SOP (draft).
 * Added only when the plan table is empty; the actual Mail / SMS recipients are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('schedule_plans')->exists()) {
            return;
        }
        $report  = 'Alert Report (Excel: Fire, Smoke, Rodent, CO2, PH3, Unknown faces)';
        $offline = 'Device Offline Report';
        $esc     = 'Escalation Report (alerts open 24+ hours)';
        $daily   = 'Every day';

        // [channel, who, role, place, kind, when, time, data[], chosen period]
        $rows = [
            ['sms', 'Warehouse Manager', 'Level 1', 'Own warehouse', 'Instant', '', '', [
                'Fire alert (with photo)', 'Smoke alert (with photo)',
                'Device offline (NVR / BTS / Workstation / CO2 & PH3 sensor)'], null],
            ['sms', 'Warehouse Manager', 'Level 1', 'Own warehouse · Unauthorized access', 'Instant', 'Night hours only', '07:00 PM to 09:00 AM', [
                'Unknown face (FRS, with photo)'], null],
            ['mail', 'Warehouse Manager', 'Level 1', 'Own warehouse', 'Instant', '', '', [
                'Fire alert (with photo)', 'Smoke alert (with photo)', 'Rodent alert (with photo)'], null],
            ['mail', 'Warehouse Manager', 'Level 1', 'Own warehouse · Fire, Smoke, Rodent, Unauthorized access', 'Scheduled', $daily, '10:00 AM', [
                $report], 'Last 24 hours'],
            ['mail', 'Warehouse Manager', 'Level 1', 'Own warehouse · Unknown face, CO2, PH3, Devices offline', 'Scheduled', $daily, '10:00 AM, 03:00 PM', [
                $report, $offline], 'Last 24 hours'],
            ['mail', 'Ro Bussiness', 'Level 2', 'Own region · Unknown face, Unauthorized access, Rodent, Fire & Smoke (open 30+ min), Devices', 'Scheduled', $daily, '10:00 AM', [
                $esc], null],
            ['mail', 'Ro Technical', 'Level 2', 'Own region · CO2, PH3', 'Scheduled', $daily, '10:00 AM', [
                $esc], null],
            ['mail', 'Ro Engineer', 'Level 2', 'Own region · HOD Engineering: devices offline due to power', 'Scheduled', $daily, '10:00 AM', [
                $esc, $offline], null],
            ['mail', 'Regional Manager', 'Level 3', 'Own region · All alerts', 'Scheduled', '7th, 14th, 21st, 28th of every month', '10:00 AM', [
                $report, $esc], 'Last 7 days'],
            ['mail', 'Admin', 'Level 4', 'All warehouses · Corporate Office · All alerts', 'Scheduled', '15th, 30th of every month', '10:00 AM', [
                $report, $esc], 'Last 15 days'],
        ];

        foreach ($rows as $i => [$channel, $who, $role, $place, $kind, $when, $time, $data, $chosen]) {
            DB::table('schedule_plans')->insert([
                'channel' => $channel, 'who' => $who, 'role' => $role, 'place' => $place, 'kind' => $kind,
                'when_text' => $when ?: null, 'time_text' => $time ?: null, 'data' => implode("\n", $data),
                'period' => $kind === 'Instant' ? 'That alert only' : SchedulePlan::periodFor($kind, $data, $chosen),
                'sort' => $i + 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Plan rows may have been edited on the page since; left as they are.
    }
};
