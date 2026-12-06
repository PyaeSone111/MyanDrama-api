<?php

namespace App\Services\Content;

use App\Models\Category;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CategoryService
{
    public function __construct(private readonly AuditLogService $auditLogs) {}

    public function create(array $data, $actor, Request $request): Category
    {
        $category = Category::query()->create([
            'name' => $data['name'],
            'name_my' => $data['name_my'] ?? null,
            'slug' => $data['slug'] ?? Str::slug($data['name']),
            'description' => $data['description'] ?? null,
            'display_order' => $data['display_order'] ?? 0,
            'is_active' => $data['is_active'] ?? true,
        ]);

        $this->auditLogs->record($actor, 'category.created', $category, $data, $request);
        CatalogCache::forgetPublic();

        return $category;
    }

    public function update(Category $category, array $data, $actor, Request $request): Category
    {
        $category->fill(collect($data)->only([
            'name', 'name_my', 'slug', 'description', 'display_order', 'is_active',
        ])->all());
        $category->save();

        $this->auditLogs->record($actor, 'category.updated', $category, $data, $request);
        CatalogCache::forgetPublic();

        return $category->fresh();
    }

    public function reorder(array $orderedIds, $actor, Request $request): void
    {
        foreach ($orderedIds as $index => $id) {
            Category::query()->where('id', $id)->orWhere('uuid', $id)->update([
                'display_order' => $index + 1,
            ]);
        }

        $this->auditLogs->record($actor, 'category.reordered', null, [
            'ids' => $orderedIds,
        ], $request);
        CatalogCache::forgetPublic();
    }

    public function delete(Category $category, $actor, Request $request): void
    {
        $category->delete();
        $this->auditLogs->record($actor, 'category.deleted', $category, [], $request);
        CatalogCache::forgetPublic();
    }

    public function restore(Category $category, $actor, Request $request): Category
    {
        $category->restore();
        $this->auditLogs->record($actor, 'category.restored', $category, [], $request);
        CatalogCache::forgetPublic();

        return $category->fresh();
    }
}
