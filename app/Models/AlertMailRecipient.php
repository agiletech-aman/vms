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
    ];

    public const SCOPE_ALL       = 'all';
    public const SCOPE_WAREHOUSE = 'warehouse';

    public const SCOPES = [
        self::SCOPE_ALL       => 'All Data (Admin)',
        self::SCOPE_WAREHOUSE => 'Warehouse Manager',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'gas'    => 'boolean',
        'camera' => 'boolean',
        'face'   => 'boolean',
        'offline' => 'boolean',
        'active' => 'boolean',
        'warehouse_ids' => 'array',
        'offline_types' => 'array',
    ];

    /** @var array{codes: array<string, true>, names: array<string, true>}|null */
    private ?array $warehouseKeys = null;

    /** @return string[] active e-mails subscribed to the group */
    public static function emailsFor(string $group): array
    {
        return static::where('active', true)->where($group, true)->pluck('email')->all();
    }

    /** @return string[] device types this recipient gets in the offline mail ([] = none) */
    public function offlineTypes(): array
    {
        if (!$this->offline) {
            return [];
        }

        return $this->offline_types === null
            ? AlertMailSetting::OFFLINE_TYPES
            : array_values(array_intersect(AlertMailSetting::OFFLINE_TYPES, $this->offline_types));
    }

    /** Group flags plus offline device types from a request (offline = at least one type chosen). */
    public static function flagsFrom(\Illuminate\Http\Request $request): array
    {
        $flags = [];
        foreach (array_keys(self::GROUPS) as $g) {
            $flags[$g] = $request->boolean($g);
        }
        $types = array_values(array_intersect(AlertMailSetting::OFFLINE_TYPES, (array) $request->input('offline_types', [])));
        $flags['offline_types'] = $types;
        $flags['offline'] = $types !== [];

        return $flags;
    }

    public function seesAll(): bool
    {
        return $this->scope !== self::SCOPE_WAREHOUSE;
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
