<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CameraAlert extends Model
{
    public const STATUS_PENDING      = 'Pending';
    public const STATUS_ACKNOWLEDGED = 'Acknowledged';

    /** The detection feed sends local time with no offset; the app itself runs in UTC. */
    public const DISPLAY_TZ = 'Asia/Kolkata';

    protected $guarded = ['id'];

    protected $casts = [
        'first_seen_at'   => 'datetime',
        'last_seen_at'    => 'datetime',
        'acknowledged_at' => 'datetime',
        'remark_at'       => 'datetime',
        'confidence'      => 'float',
        'occurrences'     => 'integer',
    ];

    public function remarkAuthor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'remark_by');
    }
}
