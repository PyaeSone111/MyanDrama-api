<?php

namespace App\Services\Content;

use App\Models\Tag;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TagService
{
    public function __construct(private readonly AuditLogService $auditLogs) {}

    public function create(array $data, $actor, Request $request): Tag
    {
        $tag = Tag::query()->create([
            'name' => $data['name'],
            'slug' => $data['slug'] ?? Str::slug($data['name']),
        ]);

        $this->auditLogs->record($actor, 'tag.created', $tag, $data, $request);

        return $tag;
    }

    public function update(Tag $tag, array $data, $actor, Request $request): Tag
    {
        $tag->fill(collect($data)->only(['name', 'slug'])->all());
        $tag->save();
        $this->auditLogs->record($actor, 'tag.updated', $tag, $data, $request);

        return $tag->fresh();
    }

    public function delete(Tag $tag, $actor, Request $request): void
    {
        $tag->delete();
        $this->auditLogs->record($actor, 'tag.deleted', $tag, [], $request);
    }
}
