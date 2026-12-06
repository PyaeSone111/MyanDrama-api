<?php

namespace App\Services\Engagement;

use App\Enums\CommentModerationStatus;
use App\Models\Comment;
use App\Models\CommentLike;
use App\Models\CommentReport;
use App\Models\Episode;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CommentService
{
    public function __construct(
        private readonly AuditLogService $auditLogs,
    ) {}

    public function listFor(Model $target, bool $includeHidden = false): array
    {
        return Comment::query()
            ->where('commentable_type', $target->getMorphClass())
            ->where('commentable_id', $target->getKey())
            ->whereNull('parent_id')
            ->when(
                ! $includeHidden,
                fn ($q) => $q->where('moderation_status', CommentModerationStatus::Approved->value),
            )
            ->with(['user', 'replies' => function ($q) use ($includeHidden) {
                $q->when(
                    ! $includeHidden,
                    fn ($inner) => $inner->where('moderation_status', CommentModerationStatus::Approved->value),
                )->with('user')->oldest('id');
            }])
            ->latest('id')
            ->get()
            ->all();
    }

    public function create(User $user, Model $target, array $data, ?Request $request = null): Comment
    {
        return DB::transaction(function () use ($user, $target, $data, $request) {
            $parent = null;

            if (! empty($data['parent_id'])) {
                $parentKey = $data['parent_id'];
                $parent = Comment::query()
                    ->where(function ($q) use ($parentKey) {
                        $q->where('uuid', $parentKey)->orWhere('id', $parentKey);
                    })
                    ->firstOrFail();

                if ($parent->commentable_type !== $target->getMorphClass()
                    || (int) $parent->commentable_id !== (int) $target->getKey()) {
                    throw ValidationException::withMessages([
                        'parent_id' => ['Parent comment does not belong to this content.'],
                    ]);
                }
            }

            $comment = Comment::query()->create([
                'user_id' => $user->id,
                'commentable_type' => $target->getMorphClass(),
                'commentable_id' => $target->getKey(),
                'parent_id' => $parent?->id,
                'body' => $data['body'],
                'moderation_status' => CommentModerationStatus::Approved,
            ]);

            if ($parent) {
                $parent->increment('reply_count');
            }

            $this->auditLogs->record($user, 'comment.created', $comment, [
                'commentable_type' => $target->getMorphClass(),
                'commentable_id' => $target->getKey(),
            ], $request);

            return $comment->load('user');
        });
    }

    public function update(User $user, Comment $comment, array $data, ?Request $request = null): Comment
    {
        if ((int) $comment->user_id !== (int) $user->id && ! $user->isAdmin()) {
            abort(403, 'You can only edit your own comments.');
        }

        $comment->forceFill([
            'body' => $data['body'],
        ])->save();

        $this->auditLogs->record($user, 'comment.updated', $comment, [], $request);

        return $comment->fresh()->load('user');
    }

    public function delete(User $user, Comment $comment, ?Request $request = null): void
    {
        if ((int) $comment->user_id !== (int) $user->id && ! $user->isAdmin()) {
            abort(403, 'You can only delete your own comments.');
        }

        DB::transaction(function () use ($user, $comment, $request) {
            if ($comment->parent_id) {
                Comment::query()->where('id', $comment->parent_id)->decrement('reply_count');
            }

            $comment->forceFill([
                'moderation_status' => CommentModerationStatus::Deleted,
            ])->save();
            $comment->delete();

            $this->auditLogs->record($user, 'comment.deleted', $comment, [], $request);
        });
    }

    public function like(User $user, Comment $comment): array
    {
        return DB::transaction(function () use ($user, $comment) {
            $like = CommentLike::query()->firstOrCreate([
                'user_id' => $user->id,
                'comment_id' => $comment->id,
            ]);

            if ($like->wasRecentlyCreated) {
                $comment->increment('like_count');
            }

            return [
                'liked' => true,
                'like_count' => (int) $comment->fresh()->like_count,
            ];
        });
    }

    public function unlike(User $user, Comment $comment): array
    {
        return DB::transaction(function () use ($user, $comment) {
            $deleted = CommentLike::query()
                ->where('user_id', $user->id)
                ->where('comment_id', $comment->id)
                ->delete();

            if ($deleted > 0) {
                $comment->decrement('like_count');
            }

            return [
                'liked' => false,
                'like_count' => (int) $comment->fresh()->like_count,
            ];
        });
    }

    public function report(User $user, Comment $comment, array $data, ?Request $request = null): CommentReport
    {
        $report = CommentReport::query()->firstOrCreate(
            [
                'user_id' => $user->id,
                'comment_id' => $comment->id,
            ],
            [
                'reason' => $data['reason'],
                'details' => $data['details'] ?? null,
                'status' => 'open',
            ],
        );

        $this->auditLogs->record($user, 'comment.reported', $comment, [
            'reason' => $data['reason'],
        ], $request);

        return $report;
    }

    public function adminPaginate(Request $request): LengthAwarePaginator
    {
        return Comment::query()
            ->with([
                'user',
                'commentable' => fn ($morphTo) => $morphTo->morphWith([
                    Episode::class => ['series'],
                ]),
            ])
            ->when($request->filled('status'), fn ($q) => $q->where('moderation_status', $request->string('status')->toString()))
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = $request->string('search')->toString();
                $q->where(function ($inner) use ($search) {
                    $inner->where('body', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->latest('id')
            ->paginate((int) $request->integer('per_page', 20));
    }

    public function approve(Comment $comment, User $actor, ?Request $request = null): Comment
    {
        $comment->forceFill([
            'moderation_status' => CommentModerationStatus::Approved,
        ])->save();

        $this->auditLogs->record($actor, 'comment.approved', $comment, [], $request);

        return $comment->fresh()->load('user');
    }

    public function hide(Comment $comment, User $actor, ?Request $request = null): Comment
    {
        $comment->forceFill([
            'moderation_status' => CommentModerationStatus::Hidden,
        ])->save();

        $this->auditLogs->record($actor, 'comment.hidden', $comment, [], $request);

        return $comment->fresh()->load('user');
    }
}
