<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CameraAlert extends Model
{
    /**
     * Full image URL for e-mails and the Excel report: the remote snapshot URL as is, otherwise
     * a signed link to this app (APP_URL) that works without login.
     */
    public function imageUrl(): string
    {
        return $this->snapshot && str_starts_with($this->snapshot, 'http')
            ? $this->snapshot
            : \Illuminate\Support\Facades\URL::signedRoute('alert.image', $this->id);
    }

    public const STATUS_PENDING      = 'Pending';
    public const STATUS_ACKNOWLEDGED = 'Acknowledged';
    public const STATUS_CLOSED       = 'Closed';

    /** The detection feed sends local time with no offset; the app itself runs in UTC. */
    public const DISPLAY_TZ = 'Asia/Kolkata';

    protected $guarded = ['id'];

    protected $casts = [
        'first_seen_at'   => 'datetime',
        'last_seen_at'    => 'datetime',
        'acknowledged_at' => 'datetime',
        'remark_at'       => 'datetime',
        'ro_remark_at'    => 'datetime',
        'closed_at'       => 'datetime',
        'confidence'      => 'float',
        'occurrences'     => 'integer',
    ];

    public function remarkAuthor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'remark_by');
    }

    public function roRemarkAuthor(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'ro_remark_by');
    }

}
