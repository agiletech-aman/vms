<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SensorAlert extends Model
{
    public const STATUS_OPEN         = 'open';
    public const STATUS_ACTION_TAKEN = 'action_taken';
    public const STATUS_CLOSED       = 'closed';

    public const LEVEL_SEVERE   = 'severe';
    public const LEVEL_CRITICAL = 'critical';

    public const TYPE_CO2 = 'co2';
    public const TYPE_PH3 = 'ph3';

    protected $guarded = ['id'];

    protected $casts = [
        'start_time'      => 'datetime',
        'start_reading'   => 'float',
        'max_reading'     => 'float',
        'max_reading_at'  => 'datetime',
        'last_reading'    => 'float',
        'last_reading_at' => 'datetime',
        'closed_at'       => 'datetime',
        'ro_remark_at'    => 'datetime',
    ];

    public function actions(): HasMany
    {
        return $this->hasMany(AlertAction::class, 'alert_id')->orderBy('id');
    }

    public function readings(): HasMany
    {
        return $this->hasMany(SensorAlertReading::class, 'alert_id')->orderBy('read_at');
    }

    public function roRemarkAuthor(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'ro_remark_by');
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }
}
