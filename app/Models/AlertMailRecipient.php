<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertMailRecipient extends Model
{
    public const GROUPS = [
        'gas'    => 'CO2 / PH3 (severe & critical)',
        'camera' => 'Fire / Smoke / Rodent',
        'face'   => 'Unknown Face',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'gas'    => 'boolean',
        'camera' => 'boolean',
        'face'   => 'boolean',
        'active' => 'boolean',
    ];

    /** @return string[] active e-mails subscribed to the group */
    public static function emailsFor(string $group): array
    {
        return static::where('active', true)->where($group, true)->pluck('email')->all();
    }
}
