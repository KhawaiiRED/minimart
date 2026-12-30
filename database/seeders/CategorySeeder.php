<?php
namespace Database\Seeders;
use App\Models\Category;
use Illuminate\Database\Seeder;
class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = ['Beverages', 'Snacks', 'Canned Goods', 'Noodles', 'Cooking Essentials', 'Dairy', 'Bread & Bakery', 'Frozen Food', 'Candy & Chocolates', 'Household', 'Personal Care', 'Baby Care', 'School Supplies', 'Rice & Grains', 'Condiments', 'Alcoholic Drinks'];
        foreach ($categories as $cat) { $slug = str()->slug($cat); Category::create(['name' => $cat, 'slug' => $slug, 'description' => "{$cat} category", 'is_active' => true]); }
    }
}
