<?php

namespace Modules\Ecommerce\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Ecommerce\Models\ShopCategory;

class ShopCategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Apparel',
                'slug' => 'apparel',
                'description' => 'Racing t-shirts, hoodies, caps, and official merchandise.',
                'status' => 'published',
            ],
            [
                'name' => 'Accessories',
                'slug' => 'accessories',
                'description' => 'Gloves, visors, keychains, stickers, and gear.',
                'status' => 'published',
            ],
            [
                'name' => 'Nutrition',
                'slug' => 'nutrition',
                'description' => 'Energy gels, hydration powders, protein bars, and supplements.',
                'status' => 'published',
            ],
        ];

        foreach ($categories as $data) {
            ShopCategory::withTrashed()->updateOrCreate(
                ['slug' => $data['slug']],
                [
                    'name' => $data['name'],
                    'parent_id' => null,
                    'description' => $data['description'],
                    'status' => $data['status'],
                    'deleted_at' => null,
                ]
            );
        }
    }
}
