<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Str;
use Modules\Ecommerce\Models\RewardTier;

class RewardTierService
{
    /**
     * Resolve the reward tier for a given lifetime points balance.
     * Returns the active tier with the highest min_points that is <= points.
     */
    public function forPoints(int $points): ?RewardTier
    {
        return RewardTier::query()
            ->where('status', 'active')
            ->where('min_points', '<=', $points)
            ->orderByDesc('min_points')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): RewardTier
    {
        return RewardTier::create([
            'name' => $data['name'],
            'slug' => $this->uniqueSlug($data['name']),
            'min_points' => (int) $data['min_points'],
            'color' => $data['color'] ?? null,
            'status' => $data['status'] ?? 'active',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(RewardTier $tier, array $data): RewardTier
    {
        $update = [];

        if (array_key_exists('name', $data) && $data['name'] !== $tier->name) {
            $update['name'] = $data['name'];
            $update['slug'] = $this->uniqueSlug($data['name'], $tier->id);
        }

        foreach (['min_points', 'color', 'status'] as $field) {
            if (array_key_exists($field, $data)) {
                $update[$field] = $data[$field];
            }
        }

        $tier->update($update);

        return $tier->fresh();
    }

    public function delete(RewardTier $tier): bool
    {
        return (bool) $tier->delete();
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'tier';
        $slug = $base;
        $i = 1;

        while (
            RewardTier::query()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }
}
