<?php

namespace Modules\Ecommerce\Services;

use App\Helpers\Helper;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\Ecommerce\Models\ShopCategory;

class ShopCategoryService
{
    /**
     * Get paginated category list with parent relation and search filter.
     */
    public function paginate(int $perPage = 15, ?string $search = null): LengthAwarePaginator
    {
        return ShopCategory::query()
            ->with('parent:id,name')
            ->when($search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Get root categories with nested children for tree dropdowns and API.
     */
    public function getTree(): Collection
    {
        return ShopCategory::query()
            ->whereNull('parent_id')
            ->where('status', 'published')
            ->with([
                'children' => function ($q) {
                    $q->where('status', 'published')->orderBy('name');
                },
            ])
            ->orderBy('name')
            ->get()
            ->map(function (ShopCategory $category) {
                return [
                    'name' => $category->name,
                    'slug' => $category->slug,
                    // 'icon_url' => $category->icon_url,
                    // 'children' => $category->children->map(function (ShopCategory $child) {
                    //     return [
                    //         'name' => $child->name,
                    //         'slug' => $child->slug,
                    //         'icon_url' => $child->icon_url,
                    //     ];
                    // })->values(),
                ];
            })
            ->values();
    }

    /**
     * Get flat list of categories suitable for parent selection dropdowns.
     *
     * @return Collection<int, ShopCategory>
     */
    public function getSelectableParents(?int $excludeId = null): Collection
    {
        return ShopCategory::query()
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->whereNull('parent_id')
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?UploadedFile $iconFile = null): ShopCategory
    {
        $iconUrl = null;

        if ($iconFile) {
            $iconUrl = Helper::uploadFile($iconFile, 'ecommerce/categories', 'category_icon');
        } elseif (isset($data['icon_url']) && is_string($data['icon_url'])) {
            $iconUrl = $data['icon_url'];
        }

        $slug = isset($data['slug']) && ! empty($data['slug'])
            ? Str::slug($data['slug'])
            : Helper::makeSlug($data['name'], 'shop_categories');

        return ShopCategory::create([
            'name' => $data['name'],
            'slug' => $slug,
            'parent_id' => ! empty($data['parent_id']) ? (int) $data['parent_id'] : null,
            'icon_url' => $iconUrl,
            'description' => $data['description'] ?? null,
            'status' => $data['status'] ?? 'published',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ShopCategory $category, array $data, ?UploadedFile $iconFile = null): ShopCategory
    {
        $update = [];

        if (array_key_exists('name', $data)) {
            $update['name'] = $data['name'];

            if (! empty($data['slug']) && $data['slug'] !== $category->slug) {
                $update['slug'] = Str::slug($data['slug']);
            } elseif ($data['name'] !== $category->name) {
                $update['slug'] = Helper::makeSlug($data['name'], 'shop_categories');
            }
        }

        if (array_key_exists('parent_id', $data)) {
            $parentId = ! empty($data['parent_id']) ? (int) $data['parent_id'] : null;
            if ($parentId !== $category->id) {
                $update['parent_id'] = $parentId;
            }
        }

        if ($iconFile) {
            if ($category->icon_url) {
                Helper::deleteFile($category->icon_url);
            }
            $update['icon_url'] = Helper::uploadFile($iconFile, 'ecommerce/categories', 'category_icon');
        } elseif (array_key_exists('icon_url', $data) && $data['icon_url'] === null && $category->icon_url) {
            Helper::deleteFile($category->icon_url);
            $update['icon_url'] = null;
        }

        foreach (['description', 'status'] as $field) {
            if (array_key_exists($field, $data)) {
                $update[$field] = $data[$field];
            }
        }

        $category->update($update);

        return $category->fresh(['parent']);
    }

    public function delete(ShopCategory $category): bool
    {
        if ($category->icon_url) {
            Helper::deleteFile($category->icon_url);
        }

        // Reassign children to root if parent deleted
        ShopCategory::where('parent_id', $category->id)->update(['parent_id' => null]);

        return (bool) $category->delete();
    }
}
