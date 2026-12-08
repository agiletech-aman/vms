<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertAction extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'action_codes'    => 'array',
        'start_time'      => 'datetime',
        'max_reading'     => 'float',
        'max_reading_at'  => 'datetime',
        'current_reading' => 'float',
    ];

    public function alert(): BelongsTo
    {
        return $this->belongsTo(SensorAlert::class, 'alert_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }
}
