<?php

namespace App\Models;

use App\Enums\VideoProcessingStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VideoUpload extends Model
{
    use HasUuid;

    protected $fillable = [
        'uuid', 'episode_id', 'uploaded_by', 'original_filename', 'bunny_video_id', 'bunny_library_id',
        'status', 'progress_percent', 'error_message', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => VideoProcessingStatus::class,
            'completed_at' => 'datetime',
        ];
    }

    public function episode(): BelongsTo
    {
        return $this->belongsTo(Episode::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
