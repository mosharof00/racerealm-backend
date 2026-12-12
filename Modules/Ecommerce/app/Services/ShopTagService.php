<?php

namespace Modules\Ecommerce\Services;

use App\Helpers\Helper;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Modules\Ecommerce\Models\ShopTag;

class ShopTagService
{
    /**
     * Get paginated tags.
     */
    public function paginate(int $perPage = 15, ?string $search = null): LengthAwarePaginator
    {
        return ShopTag::query()
            ->when($search, function ($query, $search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            })
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Get all tags for select options.
     *
     * @return Collection<int, ShopTag>
     */
    public function all(): Collection
    {
        return ShopTag::query()->orderBy('name')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): ShopTag
    {
        $slug = isset($data['slug']) && ! empty($data['slug'])
            ? Str::slug($data['slug'])
            : Helper::makeSlug($data['name'], 'shop_tags');

        return ShopTag::create([
            'name' => $data['name'],
            'slug' => $slug,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ShopTag $tag, array $data): ShopTag
    {
        $update = [];

        if (array_key_exists('name', $data)) {
            $update['name'] = $data['name'];

            if (! empty($data['slug']) && $data['slug'] !== $tag->slug) {
                $update['slug'] = Str::slug($data['slug']);
            } elseif ($data['name'] !== $tag->name) {
                $update['slug'] = Helper::makeSlug($data['name'], 'shop_tags');
            }
        }

        $tag->update($update);

        return $tag->fresh();
    }

    public function delete(ShopTag $tag): bool
    {
        return (bool) $tag->delete();
    }
}
