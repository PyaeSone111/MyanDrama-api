<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tag extends Model
{
    use HasUuid, SoftDeletes;

    protected $fillable = ['uuid', 'name', 'slug'];

    public function series(): BelongsToMany
    {
        return $this->belongsToMany(Series::class, 'series_tags')->withTimestamps();
    }
}
