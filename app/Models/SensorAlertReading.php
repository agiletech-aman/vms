<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SensorAlertReading extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'value'   => 'float',
        'read_at' => 'datetime',
    ];
}
