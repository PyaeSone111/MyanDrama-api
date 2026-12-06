<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Comment */
class CommentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'body' => $this->body,
            'moderation_status' => $this->moderation_status?->value ?? $this->moderation_status,
            'like_count' => $this->like_count,
            'reply_count' => $this->reply_count,
            'parent_id' => $this->parent_id,
            'user' => $this->whenLoaded('user', function () use ($request) {
                $payload = [
                    'uuid' => $this->user->uuid,
                    'name' => $this->user->name,
                ];

                if ($request->user()?->can('comments.moderate')) {
                    $payload['email'] = $this->user->email;
                }

                return $payload;
            }),
            'replies' => CommentResource::collection($this->whenLoaded('replies')),
            'commentable_type' => $this->commentable_type,
            'commentable_id' => $this->commentable_id,
            'commentable' => $this->whenLoaded('commentable', function () {
                $target = $this->commentable;
                if ($target instanceof \App\Models\Series) {
                    return [
                        'type' => 'series',
                        'uuid' => $target->uuid,
                        'title' => $target->title,
                        'slug' => $target->slug,
                    ];
                }
                if ($target instanceof \App\Models\Episode) {
                    return [
                        'type' => 'episode',
                        'uuid' => $target->uuid,
                        'title' => $target->title,
                        'episode_number' => $target->episode_number,
                        'series_uuid' => $target->series?->uuid,
                    ];
                }

                return null;
            }),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
