<?php

namespace Modules\Ecommerce\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Ecommerce\Models\RewardTier;

class RewardTierSeeder extends Seeder
{
    public function run(): void
    {
        $tiers = [
            ['name' => 'Bronze', 'min_points' => 5000, 'color' => '#CD7F32'],
            ['name' => 'Silver', 'min_points' => 10000, 'color' => '#C0C0C0'],
            ['name' => 'Gold', 'min_points' => 15000, 'color' => '#FFD700'],
            ['name' => 'Platinum', 'min_points' => 20000, 'color' => '#E5E4E2'],
        ];

        foreach ($tiers as $tier) {
            RewardTier::updateOrCreate(
                ['slug' => Str::slug($tier['name'])],
                [
                    'name' => $tier['name'],
                    'slug' => Str::slug($tier['name']),
                    'min_points' => $tier['min_points'],
                    'color' => $tier['color'],
                    'status' => 'active',
                ]
            );
        }
    }
}
