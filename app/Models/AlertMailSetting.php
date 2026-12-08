<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertMailSetting extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'enabled'  => 'boolean',
        'port'     => 'integer',
        'password' => 'encrypted',
    ];

    protected $hidden = ['password'];

    public static function current(): self
    {
        return static::first() ?? new static(['port' => 587, 'encryption' => 'tls', 'enabled' => false]);
    }

    public function isConfigured(): bool
    {
        return $this->host && $this->port && $this->from_address;
    }
}
