<?php

namespace App\Services\Engagement;

use App\Models\Episode;
use App\Models\Favourite;
use App\Models\Like;
use App\Models\SavedItem;
use App\Models\Series;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class InteractionService
{
    public function like(User $user, Model $target): array
    {
        return DB::transaction(function () use ($user, $target) {
            $created = Like::query()->firstOrCreate([
                'user_id' => $user->id,
                'likeable_type' => $target->getMorphClass(),
                'likeable_id' => $target->getKey(),
            ]);

            if ($created->wasRecentlyCreated && $this->hasLikeCount($target)) {
                $target->increment('like_count');
            }

            return [
                'liked' => true,
                'like_count' => $this->likeCount($target),
            ];
        });
    }

    public function unlike(User $user, Model $target): array
    {
        return DB::transaction(function () use ($user, $target) {
            $deleted = Like::query()
                ->where('user_id', $user->id)
                ->where('likeable_type', $target->getMorphClass())
                ->where('likeable_id', $target->getKey())
                ->delete();

            if ($deleted > 0 && $this->hasLikeCount($target)) {
                $target->decrement('like_count');
            }

            return [
                'liked' => false,
                'like_count' => $this->likeCount($target),
            ];
        });
    }

    public function favourite(User $user, Model $target): array
    {
        Favourite::query()->firstOrCreate([
            'user_id' => $user->id,
            'favouritable_type' => $target->getMorphClass(),
            'favouritable_id' => $target->getKey(),
        ]);

        return ['favourited' => true];
    }

    public function unfavourite(User $user, Model $target): array
    {
        Favourite::query()
            ->where('user_id', $user->id)
            ->where('favouritable_type', $target->getMorphClass())
            ->where('favouritable_id', $target->getKey())
            ->delete();

        return ['favourited' => false];
    }

    public function save(User $user, Model $target): array
    {
        SavedItem::query()->firstOrCreate([
            'user_id' => $user->id,
            'saveable_type' => $target->getMorphClass(),
            'saveable_id' => $target->getKey(),
        ]);

        return ['saved' => true];
    }

    public function unsave(User $user, Model $target): array
    {
        SavedItem::query()
            ->where('user_id', $user->id)
            ->where('saveable_type', $target->getMorphClass())
            ->where('saveable_id', $target->getKey())
            ->delete();

        return ['saved' => false];
    }

    public function statesFor(?User $user, Model $target): array
    {
        if (! $user) {
            return [
                'liked' => false,
                'favourited' => false,
                'saved' => false,
                'like_count' => $this->likeCount($target),
            ];
        }

        return [
            'liked' => Like::query()
                ->where('user_id', $user->id)
                ->where('likeable_type', $target->getMorphClass())
                ->where('likeable_id', $target->getKey())
                ->exists(),
            'favourited' => Favourite::query()
                ->where('user_id', $user->id)
                ->where('favouritable_type', $target->getMorphClass())
                ->where('favouritable_id', $target->getKey())
                ->exists(),
            'saved' => SavedItem::query()
                ->where('user_id', $user->id)
                ->where('saveable_type', $target->getMorphClass())
                ->where('saveable_id', $target->getKey())
                ->exists(),
            'like_count' => $this->likeCount($target),
        ];
    }

    /**
     * @return list<Series|Episode>
     */
    public function listFavourites(User $user): array
    {
        return Favourite::query()
            ->where('user_id', $user->id)
            ->with('favouritable')
            ->latest('id')
            ->get()
            ->pluck('favouritable')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return list<Series|Episode>
     */
    public function listSaved(User $user): array
    {
        return SavedItem::query()
            ->where('user_id', $user->id)
            ->with('saveable')
            ->latest('id')
            ->get()
            ->pluck('saveable')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return list<Series|Episode>
     */
    public function listLikes(User $user): array
    {
        return Like::query()
            ->where('user_id', $user->id)
            ->with('likeable')
            ->latest('id')
            ->get()
            ->pluck('likeable')
            ->filter()
            ->values()
            ->all();
    }

    private function hasLikeCount(Model $target): bool
    {
        return array_key_exists('like_count', $target->getAttributes())
            || $target->isFillable('like_count');
    }

    private function likeCount(Model $target): int
    {
        if ($this->hasLikeCount($target)) {
            return (int) $target->fresh()?->like_count;
        }

        return Like::query()
            ->where('likeable_type', $target->getMorphClass())
            ->where('likeable_id', $target->getKey())
            ->count();
    }
}
