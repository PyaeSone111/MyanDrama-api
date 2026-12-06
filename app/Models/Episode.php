<?php

namespace App\Models;

use App\Enums\EpisodeAccessType;
use App\Enums\PublicationStatus;
use App\Enums\VideoProcessingStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Episode extends Model
{
    use HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'series_id',
        'episode_number',
        'title',
        'description',
        'thumbnail_path',
        'bunny_video_id',
        'bunny_library_id',
        'duration_seconds',
        'access_type',
        'video_processing_status',
        'publication_status',
        'release_date',
        'display_order',
        'view_count',
        'like_count',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'access_type' => EpisodeAccessType::class,
            'video_processing_status' => VideoProcessingStatus::class,
            'publication_status' => PublicationStatus::class,
            'release_date' => 'datetime',
        ];
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(Series::class);
    }

    public function subtitles(): HasMany
    {
        return $this->hasMany(EpisodeSubtitle::class);
    }

    public function uploads(): HasMany
    {
        return $this->hasMany(VideoUpload::class);
    }

    public function likes(): MorphMany
    {
        return $this->morphMany(Like::class, 'likeable');
    }

    public function favourites(): MorphMany
    {
        return $this->morphMany(Favourite::class, 'favouritable');
    }

    public function savedItems(): MorphMany
    {
        return $this->morphMany(SavedItem::class, 'saveable');
    }

    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    public function isVideoReady(): bool
    {
        return $this->video_processing_status === VideoProcessingStatus::Ready
            && filled($this->bunny_video_id);
    }
}
