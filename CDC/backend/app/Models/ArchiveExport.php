<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Upgrade 4.12: one archive ZIP (see App\Services\ArchiveService). */
class ArchiveExport extends Model
{
    protected $fillable = [
        'user_id', 'placement_cycle_id', 'cycle_name', 'from_date', 'to_date', 'path', 'size', 'sha256', 'contents',
        'downloaded_at', 'purged_at', 'backup_path',
    ];

    protected $casts = [
        'from_date' => 'date:Y-m-d',
        'to_date' => 'date:Y-m-d',
        'contents' => 'array',
        'downloaded_at' => 'datetime',
        'purged_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function placementCycle(): BelongsTo
    {
        return $this->belongsTo(PlacementCycle::class);
    }

    /** Only an archive of one whole placement (no date range) can unlock deleting that placement's data. */
    public function isWholeCycle(): bool
    {
        return $this->placement_cycle_id !== null && $this->from_date === null && $this->to_date === null;
    }
}
