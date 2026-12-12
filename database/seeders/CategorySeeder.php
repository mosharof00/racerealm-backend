<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Categories per product spec (image: Event category)
        $categories = [
            // ---- Event categories ----
            ['name' => 'Running',  'type' => 'event', 'sort_order' => 1],
            ['name' => 'Walking',  'type' => 'event', 'sort_order' => 2],
            ['name' => 'Cycling',  'type' => 'event', 'sort_order' => 3],
            ['name' => 'Swimming', 'type' => 'event', 'sort_order' => 4],
            ['name' => 'Hiking',   'type' => 'event', 'sort_order' => 5],

            // ---- Club categories ----
            ['name' => 'Run Club',     'type' => 'club', 'sort_order' => 1],
            ['name' => 'Cycling Club', 'type' => 'club', 'sort_order' => 2],
            ['name' => 'Trail & Hiking', 'type' => 'club', 'sort_order' => 3],
            ['name' => 'Corporate',    'type' => 'club', 'sort_order' => 4],
            ['name' => 'Community',    'type' => 'club', 'sort_order' => 5],
        ];

        foreach ($categories as $category) {
            Category::updateOrCreate(
                ['slug' => Str::slug($category['name'])],
                [
                    'name' => $category['name'],
                    'slug' => Str::slug($category['name']),
                    'type' => $category['type'],
                    'sort_order' => $category['sort_order'],
                ]
            );
        }
    }
}
