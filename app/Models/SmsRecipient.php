<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Who gets alert SMS. With no number of its own (Warehouse / Regional Manager type),
 * the SMS goes to the mobile numbers on the matching manager user accounts.
 * Warehouse matching uses the same rules as Alert Mail recipients.
 */
class SmsRecipient extends Model
{
    public const SCOPES = [
        AlertMailRecipient::SCOPE_WAREHOUSE => 'Warehouse Manager',
        AlertMailRecipient::SCOPE_REGION    => 'Regional Manager',
        AlertMailRecipient::SCOPE_ALL       => 'All warehouses',
    ];

    public const DEFAULT_TIMES = ['10:00', '18:00'];

    protected $guarded = ['id'];

    protected $casts = [
        'warehouse_ids' => 'array',
        'region_names'  => 'array',
        'days'          => 'array',
        'report_times'  => 'array',
        'sms_instant'   => 'boolean',
        'sms_report'    => 'boolean',
        'sms_types'     => 'array',
        'active'        => 'boolean',
    ];

    private ?AlertMailRecipient $matcher = null;

    /** @return string[] SMS types this recipient gets (null in the DB = all) */
    public function types(): array
    {
        $types = array_values(array_intersect(array_keys(SmsSetting::TYPES), (array) ($this->sms_types ?? [])));

        return $this->sms_types === null ? array_keys(SmsSetting::TYPES) : $types;
    }

    /** Active and subscribed to this SMS type. */
    public function wants(string $type): bool
    {
        return $this->active && in_array($type, $this->types(), true);
    }

    /** Active recipients that get this SMS type. */
    public static function for(string $type): \Illuminate\Support\Collection
    {
        return static::where('active', true)->get()->filter(fn (self $r) => $r->wants($type))->values();
    }

    /** True when an FRS log of this warehouse (name or code) belongs to this recipient. */
    public function allowsWarehouse(?string ...$values): bool
    {
        $this->matcher ??= new AlertMailRecipient([
            'scope'         => $this->scope,
            'warehouse_ids' => $this->warehouse_ids,
            'region_names'  => $this->region_names,
        ]);

        return $this->matcher->allowsWarehouse(...$values);
    }

    /** @return int[] ISO weekdays (default every day) */
    public function days(): array
    {
        $days = array_values(array_intersect(array_keys(AlertMailRecipient::DAYS), array_map('intval', $this->days ?? [])));

        return $days ?: array_keys(AlertMailRecipient::DAYS);
    }

    public function sendsOn(\DateTimeInterface $at): bool
    {
        return in_array((int) $at->format('N'), $this->days(), true);
    }

    /** @return string[] sorted "HH:MM" IST */
    public function reportTimes(): array
    {
        return AlertMailSetting::normalizeTimes($this->report_times ?? []) ?: self::DEFAULT_TIMES;
    }

    public function scopeText(): string
    {
        if ($this->scope === AlertMailRecipient::SCOPE_REGION) {
            return 'Region: ' . (implode(', ', $this->region_names ?? []) ?: '-');
        }
        if ($this->scope === AlertMailRecipient::SCOPE_WAREHOUSE) {
            $ids = $this->warehouse_ids ?? [];
            $names = $ids ? \Illuminate\Support\Facades\DB::table('warehouses')->whereIn('id', $ids)->orderBy('warehouse')->pluck('warehouse')->all() : [];

            return 'Warehouse: ' . (implode(', ', $names) ?: '-');
        }

        return 'All warehouses';
    }

    /** Short place name for the SMS text: one warehouse / region name, or "your warehouses". */
    public function placeLabel(): string
    {
        if ($this->scope === AlertMailRecipient::SCOPE_REGION && count($this->region_names ?? []) === 1) {
            return $this->region_names[0] . ' region';
        }
        if ($this->scope === AlertMailRecipient::SCOPE_WAREHOUSE && count($this->warehouse_ids ?? []) === 1) {
            return (string) \Illuminate\Support\Facades\DB::table('warehouses')->where('id', $this->warehouse_ids[0])->value('warehouse');
        }

        return $this->scope === AlertMailRecipient::SCOPE_ALL ? 'All warehouses' : 'your warehouses';
    }

    /** No own number: the SMS goes to the Warehouse / Regional Manager accounts of the selected places. */
    public function isAuto(): bool
    {
        return trim((string) $this->phone) === '' && $this->scope !== AlertMailRecipient::SCOPE_ALL;
    }

    /** Manager user accounts (with a mobile number) behind an auto recipient. */
    public function autoUsers(): \Illuminate\Support\Collection
    {
        if (!$this->isAuto()) {
            return collect();
        }
        $q = User::whereNotNull('mobile')->where('mobile', '<>', '');
        if ($this->scope === AlertMailRecipient::SCOPE_WAREHOUSE) {
            $ids = array_map('intval', $this->warehouse_ids ?? []);
            if ($ids === []) {
                return collect();
            }
            $q->role('warehouse_officer')->whereIn('warehouse_id', $ids);
        } else {
            $norm = fn ($v) => preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $v));
            $want = array_map($norm, $this->region_names ?? []);
            $regionIds = \Illuminate\Support\Facades\DB::table('regions')->get(['id', 'name'])
                ->filter(fn ($r) => in_array($norm($r->name), $want, true))->pluck('id')->all();
            if ($regionIds === []) {
                return collect();
            }
            $q->role('region_officer')->whereIn('region_id', $regionIds);
        }

        return $q->get(['id', 'name', 'mobile']);
    }

    /** @return string[] numbers this recipient sends to: its own number, or its managers' numbers */
    public function phones(): array
    {
        if (!$this->isAuto()) {
            return trim((string) $this->phone) === '' ? [] : [$this->phone];
        }

        return $this->autoUsers()->pluck('mobile')
            ->map(fn ($m) => substr(preg_replace('/\D/', '', (string) $m), -10))
            ->filter(fn ($m) => preg_match('/^[6-9]\d{9}$/', $m))->unique()->values()->all();
    }

    public function maskedPhone(): string
    {
        $p = (string) $this->phone;

        return $p === '' ? 'auto' : substr($p, 0, 2) . '******' . substr($p, -2);
    }
}
