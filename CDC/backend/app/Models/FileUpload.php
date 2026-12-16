<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Upgrade 2.7: one uploaded file in the Upload Log (written only by App\Services\FileUploadService). */
class FileUpload extends Model
{
    protected $fillable = [
        'user_id', 'type', 'purpose', 'original_name', 'mime', 'size',
        'original_disk', 'original_path', 'stored_disk', 'stored_path', 'uploadable_type', 'uploadable_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function uploadable(): MorphTo
    {
        return $this->morphTo();
    }
}
