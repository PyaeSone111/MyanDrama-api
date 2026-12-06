<?php

namespace App\Models;

use App\Enums\PublicationStatus;
use App\Enums\ReleaseStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Series extends Model
{
    use HasUuid, SoftDeletes;

    protected $table = 'series';

    protected $fillable = [
        'uuid',
        'title',
        'title_my',
        'original_title',
        'slug',
        'short_description',
        'description',
        'cover_image_path',
        'landscape_banner_path',
        'trailer_video_id',
        'original_language',
        'subtitle_languages',
        'country',
        'release_year',
        'cast',
        'director',
        'expected_total_episodes',
        'free_episode_count',
        'publication_status',
        'release_status',
        'is_featured',
        'is_recommended',
        'trending_override',
        'display_order',
        'view_count',
        'like_count',
        'trending_score',
        'published_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'subtitle_languages' => 'array',
            'publication_status' => PublicationStatus::class,
            'release_status' => ReleaseStatus::class,
            'is_featured' => 'boolean',
            'is_recommended' => 'boolean',
            'trending_override' => 'boolean',
            'published_at' => 'datetime',
            'trending_score' => 'decimal:4',
        ];
    }

    public function episodes(): HasMany
    {
        return $this->hasMany(Episode::class)->orderBy('episode_number');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_series')->withTimestamps();
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'series_tags')->withTimestamps();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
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

    public function publishedEpisodesCount(): int
    {
        return $this->episodes()
            ->where('publication_status', PublicationStatus::Published->value)
            ->count();
    }
}
