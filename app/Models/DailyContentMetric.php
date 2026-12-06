<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DailyContentMetric extends Model
{
    protected $fillable = [
        'metric_date', 'content_type', 'content_id', 'qualified_views', 'watch_time_seconds',
        'likes', 'favourites', 'saves', 'comments',
    ];

    protected function casts(): array
    {
        return ['metric_date' => 'date'];
    }

    public function content(): MorphTo
    {
        return $this->morphTo();
    }
}
