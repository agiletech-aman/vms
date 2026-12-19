<?php

namespace App\Models;

use App\Services\WarehouseResolverService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class AlertMailRecipient extends Model
{
    public const GROUPS = [
        'gas'    => 'CO2 / PH3 (severe & critical)',
        'camera' => 'Fire / Smoke / Rodent',
        'face'   => 'Unknown Face',
        'offline' => 'Device Offline',
        'device'  => 'NVR / BTS / Workstation (instant)',
    ];

    /** Groups that make up the single "Instant Alerts" switch; which types go out is set by the instant toggles. */
    public const INSTANT_GROUPS = ['gas', 'camera', 'face', 'device'];

    /** Switches shown on the Alert Mail page (add form and recipient table). */
    public const RECEIVES = [
        'instant' => 'Instant Alerts',
        'report'  => 'Alert Report',
        'offline' => 'Device Offline Report',
        'escalation' => 'Escalation Report',
    ];

    /** Group flags from the page switches: "instant" sets every instant group. */
    public static function flagsFrom(\Illuminate\Http\Request $request): array
    {
        $flags = array_fill_keys(self::INSTANT_GROUPS, $request->boolean('instant'));
        $flags['report']  = $request->boolean('report');
        $flags['offline'] = $request->boolean('offline');
        $flags['escalation'] = $request->boolean('escalation');

        return $flags;
    }

    /** "Instant Alerts" switch state: on when any instant group is on. */
    public function getInstantAttribute(): bool
    {
        foreach (self::INSTANT_GROUPS as $g) {
            if ($this->$g) {
                return true;
            }
        }

        return false;
    }

    /** ISO weekday => label */
    public const DAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    /** Alert report sheets each group gets. */
    public const REPORT_SHEETS = [
        'gas'    => ['CO2', 'PH3'],
        'camera' => ['Fire', 'Smoke', 'Rodent'],
        'face'   => ['Unknown Faces'],
    ];

    public const SCOPE_ALL       = 'all';
    public const SCOPE_WAREHOUSE = 'warehouse';
    public const SCOPE_REGION    = 'region';

    public const SCOPES = [
        self::SCOPE_ALL       => 'All Data (Admin)',
        self::SCOPE_WAREHOUSE => 'Warehouse Manager',
        self::SCOPE_REGION    => 'Regional Manager',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'gas'    => 'boolean',
        'camera' => 'boolean',
        'face'   => 'boolean',
        'offline' => 'boolean',
        'device'  => 'boolean',
        'report'  => 'boolean',
        'escalation' => 'boolean',
        'active' => 'boolean',
        'warehouse_ids' => 'array',
        'region_names'  => 'array',
        'days'          => 'array',
        'report_times'  => 'array',
        'offline_times' => 'array',
        'report_days'   => 'integer',
    ];

    /** @var array{codes: array<string, true>, names: array<string, true>}|null */
    private ?array $warehouseKeys = null;

    /** @return string[] active e-mails subscribed to the group */
    public static function emailsFor(string $group): array
    {
        return static::where('active', true)->where($group, true)->pluck('email')->all();
    }

    /** @return int[] ISO weekdays this recipient gets the scheduled reports on (default: every day) */
    public function days(): array
    {
        $days = array_values(array_intersect(array_keys(self::DAYS), array_map('intval', $this->days ?? [])));

        return $days ?: array_keys(self::DAYS);
    }

    public function sendsOn(\DateTimeInterface $at): bool
    {
        return in_array((int) $at->format('N'), $this->days(), true);
    }

    /** @return string[] own send times, or the default ones (alert report and offline report go out together) */
    public function reportTimes(): array
    {
        return AlertMailSetting::normalizeTimes($this->report_times ?? []) ?: self::defaults()->reportTimes();
    }

    /** @return string[] same as the send times: one set of times per recipient */
    public function offlineTimes(): array
    {
        return $this->reportTimes();
    }

    /** Default schedule, read once per request / command run (many recipients are checked every minute). */
    private static function defaults(): AlertMailSetting
    {
        static $settings = null;

        return $settings ??= AlertMailSetting::current();
    }

    public function hasOwnSchedule(): bool
    {
        return !empty($this->days) || !empty($this->report_times) || !empty($this->report_days);
    }

    /** @return string[] alert report sheets this recipient gets: all of them when "Alert Report" is on */
    public function reportSheets(): array
    {
        return $this->report ? array_merge(...array_values(self::REPORT_SHEETS)) : [];
    }

    /** Short text for the list page, e.g. "Mon, Tue · 10:00, 15:00". */
    public function scheduleSummary(): string
    {
        $days = $this->days();
        $dayText = count($days) === 7 ? 'Every day' : implode(', ', array_map(fn ($d) => self::DAYS[$d], $days));

        return $dayText . ' · ' . (implode(', ', $this->reportTimes()) ?: 'no time') . ' · ' . $this->periodText();
    }

    /** How much data the alert report covers, e.g. "last 7 days" or "since previous send". */
    public function periodText(): string
    {
        return $this->report_days
            ? 'last ' . $this->report_days . ' day' . ($this->report_days > 1 ? 's' : '')
            : 'since previous send';
    }

    public function seesAll(): bool
    {
        return !in_array($this->scope, [self::SCOPE_WAREHOUSE, self::SCOPE_REGION], true);
    }

    /**
     * Limits an alert query to this recipient's warehouses. Alert tables store
     * the upstream WH-code (e.g. WH070), so that is the default column.
     * A warehouse recipient with no warehouses gets an empty result, never all data.
     */
    public function applyWarehouseScope(Builder $query, string $column = 'warehouse_code'): Builder
    {
        if ($this->seesAll()) {
            return $query;
        }

        $codes = array_map('strtoupper', array_keys($this->warehouseKeys()['codes']));

        return $codes === [] ? $query->whereRaw('1 = 0') : $query->whereIn($column, $codes);
    }

    /**
     * Whether a row from a feed or report belongs to this recipient. Pass every
     * identifier the row has (WH-code, warehouse name, CWC code); any match is enough.
     */
    public function allowsWarehouse(?string ...$values): bool
    {
        if ($this->seesAll()) {
            return true;
        }

        $keys = $this->warehouseKeys();
        foreach ($values as $value) {
            $v = self::norm($value);
            if ($v !== '' && (isset($keys['codes'][$v]) || isset($keys['names'][$v]))) {
                return true;
            }
        }

        return false;
    }

    /** @return string[] names of the assigned warehouses, for the list page */
    public function warehouseNames(): array
    {
        $ids = $this->warehouse_ids ?? [];

        return $ids ? DB::table('warehouses')->whereIn('id', $ids)->orderBy('warehouse')->pluck('warehouse')->all() : [];
    }

    /**
     * Codes and names that identify the assigned warehouses in alert data:
     * the local name, the NMS name and the WH-code built from its location id.
     * Keys are lower-case.
     */
    private function warehouseKeys(): array
    {
        if ($this->warehouseKeys !== null) {
            return $this->warehouseKeys;
        }

        $codes = $names = [];

        if ($this->scope === self::SCOPE_REGION) {
            // Same rule as the Regional Manager login: warehouses whose NMS region name matches.
            $regions = array_map(fn ($r) => strtoupper(trim((string) $r)), $this->region_names ?? []);
            $rows = $regions
                ? DB::table('warehouse_id_maps')->whereIn(DB::raw('UPPER(TRIM(region_name))'), $regions)->get(['location_id', 'warehouse_name'])
                : collect();
            foreach ($rows as $row) {
                if (!empty($row->location_id)) {
                    $codes[self::norm('WH' . str_pad((string) $row->location_id, 3, '0', STR_PAD_LEFT))] = true;
                }
                $names[self::norm($row->warehouse_name ?? null)] = true;
            }
            unset($names['']);

            return $this->warehouseKeys = ['codes' => $codes, 'names' => $names];
        }

        $resolver = app(WarehouseResolverService::class);

        foreach (DB::table('warehouses')->whereIn('id', $this->warehouse_ids ?? [])->get() as $wh) {
            $names[self::norm($wh->warehouse ?? null)] = true;

            $ids = $resolver->idsForLocalWarehouse((int) $wh->id);
            if (!empty($ids['location_id'])) {
                $codes[self::norm('WH' . str_pad((string) $ids['location_id'], 3, '0', STR_PAD_LEFT))] = true;
            }
            if (!empty($ids['warehouse_name'])) {
                $names[self::norm($ids['warehouse_name'])] = true;
            }
        }
        unset($names['']);

        return $this->warehouseKeys = ['codes' => $codes, 'names' => $names];
    }

    private static function norm(?string $value): string
    {
        return strtolower(trim((string) $value));
    }
}
