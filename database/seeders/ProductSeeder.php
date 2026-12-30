<?php
namespace Database\Seeders;
use App\Models\Product;
use Illuminate\Database\Seeder;
class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            // Beverages (category_id = 1)
            ['name' => 'Coca-Cola 1.5L', 'category_id' => 1, 'supplier_id' => 1, 'cost_price' => 50.00, 'selling_price' => 60.00, 'current_stock' => 120, 'minimum_stock' => 20, 'maximum_stock' => 200, 'unit' => 'Bottle'],
            ['name' => 'Mountain Dew 1.5L', 'category_id' => 1, 'supplier_id' => 1, 'cost_price' => 50.00, 'selling_price' => 60.00, 'current_stock' => 80, 'minimum_stock' => 20, 'maximum_stock' => 150, 'unit' => 'Bottle'],
            ['name' => 'Royal 1.5L', 'category_id' => 1, 'supplier_id' => 1, 'cost_price' => 50.00, 'selling_price' => 60.00, 'current_stock' => 60, 'minimum_stock' => 15, 'maximum_stock' => 100, 'unit' => 'Bottle'],
            ['name' => 'Sprite 1.5L', 'category_id' => 1, 'supplier_id' => 1, 'cost_price' => 50.00, 'selling_price' => 60.00, 'current_stock' => 45, 'minimum_stock' => 15, 'maximum_stock' => 100, 'unit' => 'Bottle'],
            ['name' => 'Pocari Sweat 500ml', 'category_id' => 1, 'supplier_id' => 1, 'cost_price' => 28.00, 'selling_price' => 35.00, 'current_stock' => 35, 'minimum_stock' => 10, 'maximum_stock' => 80, 'unit' => 'Bottle'],
            ['name' => 'C2 Green Tea 500ml', 'category_id' => 1, 'supplier_id' => 1, 'cost_price' => 14.00, 'selling_price' => 18.00, 'current_stock' => 100, 'minimum_stock' => 30, 'maximum_stock' => 200, 'unit' => 'Bottle'],
            ['name' => 'Nestea Iced Tea 500ml', 'category_id' => 1, 'supplier_id' => 1, 'cost_price' => 16.00, 'selling_price' => 22.00, 'current_stock' => 70, 'minimum_stock' => 20, 'maximum_stock' => 150, 'unit' => 'Bottle'],
            ['name' => 'Mineral Water 1L', 'category_id' => 1, 'supplier_id' => 7, 'cost_price' => 10.00, 'selling_price' => 13.00, 'current_stock' => 200, 'minimum_stock' => 50, 'maximum_stock' => 300, 'unit' => 'Bottle'],

            // Snacks (category_id = 2)
            ['name' => 'Piattos Sour Cream', 'category_id' => 2, 'supplier_id' => 2, 'cost_price' => 20.00, 'selling_price' => 27.00, 'current_stock' => 150, 'minimum_stock' => 30, 'maximum_stock' => 250, 'unit' => 'Pouch'],
            ['name' => 'Piattos Cheese', 'category_id' => 2, 'supplier_id' => 2, 'cost_price' => 20.00, 'selling_price' => 27.00, 'current_stock' => 130, 'minimum_stock' => 30, 'maximum_stock' => 250, 'unit' => 'Pouch'],
            ['name' => 'Nova Country Cheddar', 'category_id' => 2, 'supplier_id' => 2, 'cost_price' => 20.00, 'selling_price' => 27.00, 'current_stock' => 90, 'minimum_stock' => 20, 'maximum_stock' => 200, 'unit' => 'Pouch'],
            ['name' => 'Chippy BBQ', 'category_id' => 2, 'supplier_id' => 2, 'cost_price' => 10.00, 'selling_price' => 14.00, 'current_stock' => 200, 'minimum_stock' => 40, 'maximum_stock' => 300, 'unit' => 'Pouch'],
            ['name' => 'Oishi Cracklings', 'category_id' => 2, 'supplier_id' => 2, 'cost_price' => 8.00, 'selling_price' => 11.00, 'current_stock' => 180, 'minimum_stock' => 40, 'maximum_stock' => 300, 'unit' => 'Pouch'],
            ['name' => 'Jack n Jill Chippy', 'category_id' => 2, 'supplier_id' => 2, 'cost_price' => 8.00, 'selling_price' => 11.00, 'current_stock' => 160, 'minimum_stock' => 30, 'maximum_stock' => 250, 'unit' => 'Pouch'],
            ['name' => 'Moby Stick', 'category_id' => 2, 'supplier_id' => 2, 'cost_price' => 6.00, 'selling_price' => 9.00, 'current_stock' => 250, 'minimum_stock' => 50, 'maximum_stock' => 400, 'unit' => 'Pouch'],

            // Canned Goods (category_id = 3)
            ['name' => 'Corned Beef 150g', 'category_id' => 3, 'supplier_id' => 4, 'cost_price' => 33.00, 'selling_price' => 42.00, 'current_stock' => 80, 'minimum_stock' => 20, 'maximum_stock' => 150, 'unit' => 'Can'],
            ['name' => 'Corned Tuna 155g', 'category_id' => 3, 'supplier_id' => 8, 'cost_price' => 22.00, 'selling_price' => 30.00, 'current_stock' => 100, 'minimum_stock' => 25, 'maximum_stock' => 180, 'unit' => 'Can'],
            ['name' => 'Sardines 155g', 'category_id' => 3, 'supplier_id' => 8, 'cost_price' => 15.00, 'selling_price' => 20.00, 'current_stock' => 120, 'minimum_stock' => 30, 'maximum_stock' => 200, 'unit' => 'Can'],
            ['name' => 'Luncheon Meat 150g', 'category_id' => 3, 'supplier_id' => 4, 'cost_price' => 28.00, 'selling_price' => 37.00, 'current_stock' => 60, 'minimum_stock' => 15, 'maximum_stock' => 120, 'unit' => 'Can'],
            ['name' => 'Pork & Beans 155g', 'category_id' => 3, 'supplier_id' => 8, 'cost_price' => 18.00, 'selling_price' => 23.00, 'current_stock' => 90, 'minimum_stock' => 20, 'maximum_stock' => 150, 'unit' => 'Can'],
            ['name' => 'Tomato Sauce 115g', 'category_id' => 3, 'supplier_id' => 8, 'cost_price' => 12.00, 'selling_price' => 16.00, 'current_stock' => 110, 'minimum_stock' => 25, 'maximum_stock' => 180, 'unit' => 'Can'],

            // Noodles (category_id = 4)
            ['name' => 'Lucky Me Beef 40g', 'category_id' => 4, 'supplier_id' => 4, 'cost_price' => 7.50, 'selling_price' => 10.00, 'current_stock' => 300, 'minimum_stock' => 60, 'maximum_stock' => 500, 'unit' => 'Pack'],
            ['name' => 'Lucky Me Chicken 40g', 'category_id' => 4, 'supplier_id' => 4, 'cost_price' => 7.50, 'selling_price' => 10.00, 'current_stock' => 280, 'minimum_stock' => 60, 'maximum_stock' => 500, 'unit' => 'Pack'],
            ['name' => 'Lucky Me Pancit Canton', 'category_id' => 4, 'supplier_id' => 4, 'cost_price' => 12.00, 'selling_price' => 16.00, 'current_stock' => 200, 'minimum_stock' => 40, 'maximum_stock' => 350, 'unit' => 'Pack'],
            ['name' => 'Nissin Cup Noodles Beef', 'category_id' => 4, 'supplier_id' => 4, 'cost_price' => 22.00, 'selling_price' => 30.00, 'current_stock' => 80, 'minimum_stock' => 20, 'maximum_stock' => 150, 'unit' => 'Cup'],
            ['name' => 'Nissin Cup Noodles Seafood', 'category_id' => 4, 'supplier_id' => 4, 'cost_price' => 22.00, 'selling_price' => 30.00, 'current_stock' => 70, 'minimum_stock' => 20, 'maximum_stock' => 150, 'unit' => 'Cup'],

            // Cooking Essentials (category_id = 5)
            ['name' => 'Mang Tomas 370ml', 'category_id' => 5, 'supplier_id' => 4, 'cost_price' => 28.00, 'selling_price' => 38.00, 'current_stock' => 50, 'minimum_stock' => 10, 'maximum_stock' => 100, 'unit' => 'Bottle'],
            ['name' => 'Datu Puti Vinegar 1L', 'category_id' => 5, 'supplier_id' => 4, 'cost_price' => 22.00, 'selling_price' => 30.00, 'current_stock' => 40, 'minimum_stock' => 10, 'maximum_stock' => 80, 'unit' => 'Bottle'],
            ['name' => 'Datu Puti Soy Sauce 1L', 'category_id' => 5, 'supplier_id' => 4, 'cost_price' => 24.00, 'selling_price' => 32.00, 'current_stock' => 45, 'minimum_stock' => 10, 'maximum_stock' => 80, 'unit' => 'Bottle'],
            ['name' => 'Cooking Oil 1L', 'category_id' => 5, 'supplier_id' => 3, 'cost_price' => 50.00, 'selling_price' => 65.00, 'current_stock' => 30, 'minimum_stock' => 10, 'maximum_stock' => 60, 'unit' => 'Bottle'],
            ['name' => 'Magic Sarap 8g', 'category_id' => 5, 'supplier_id' => 4, 'cost_price' => 4.00, 'selling_price' => 6.00, 'current_stock' => 400, 'minimum_stock' => 80, 'maximum_stock' => 600, 'unit' => 'Pack'],
            ['name' => 'Ajinomoto MSG 100g', 'category_id' => 5, 'supplier_id' => 4, 'cost_price' => 10.00, 'selling_price' => 14.00, 'current_stock' => 100, 'minimum_stock' => 25, 'maximum_stock' => 200, 'unit' => 'Pack'],

            // Dairy (category_id = 6)
            ['name' => 'Alaska Evaporada 370ml', 'category_id' => 6, 'supplier_id' => 7, 'cost_price' => 26.00, 'selling_price' => 35.00, 'current_stock' => 60, 'minimum_stock' => 15, 'maximum_stock' => 120, 'unit' => 'Can'],
            ['name' => 'Alaska Condensada 370ml', 'category_id' => 6, 'supplier_id' => 7, 'cost_price' => 32.00, 'selling_price' => 42.00, 'current_stock' => 55, 'minimum_stock' => 15, 'maximum_stock' => 100, 'unit' => 'Can'],
            ['name' => 'Bear Brand 900g', 'category_id' => 6, 'supplier_id' => 1, 'cost_price' => 90.00, 'selling_price' => 110.00, 'current_stock' => 25, 'minimum_stock' => 8, 'maximum_stock' => 50, 'unit' => 'Pack'],
            ['name' => 'Magnolia Butter 225g', 'category_id' => 6, 'supplier_id' => 7, 'cost_price' => 65.00, 'selling_price' => 82.00, 'current_stock' => 20, 'minimum_stock' => 5, 'maximum_stock' => 40, 'unit' => 'Bar'],
            ['name' => 'Queensland Fresh Milk 1L', 'category_id' => 6, 'supplier_id' => 7, 'cost_price' => 70.00, 'selling_price' => 88.00, 'current_stock' => 15, 'minimum_stock' => 5, 'maximum_stock' => 30, 'unit' => 'Tetra'],

            // Frozen Food (category_id = 8)
            ['name' => 'Purefoods Luncheon Meat', 'category_id' => 8, 'supplier_id' => 3, 'cost_price' => 48.00, 'selling_price' => 62.00, 'current_stock' => 40, 'minimum_stock' => 10, 'maximum_stock' => 80, 'unit' => 'Pack'],
            ['name' => 'Tender Juicy Hotdog', 'category_id' => 8, 'supplier_id' => 3, 'cost_price' => 58.00, 'selling_price' => 75.00, 'current_stock' => 35, 'minimum_stock' => 10, 'maximum_stock' => 70, 'unit' => 'Pack'],
            ['name' => 'Magnolia Chicken Nuggets', 'category_id' => 8, 'supplier_id' => 3, 'cost_price' => 85.00, 'selling_price' => 108.00, 'current_stock' => 20, 'minimum_stock' => 5, 'maximum_stock' => 50, 'unit' => 'Box'],
            ['name' => 'Fish Fillet 500g', 'category_id' => 8, 'supplier_id' => 8, 'cost_price' => 72.00, 'selling_price' => 95.00, 'current_stock' => 15, 'minimum_stock' => 5, 'maximum_stock' => 40, 'unit' => 'Pack'],

            // Candy & Chocolates (category_id = 9)
            ['name' => 'Flat Tops 25g', 'category_id' => 9, 'supplier_id' => 2, 'cost_price' => 10.00, 'selling_price' => 14.00, 'current_stock' => 150, 'minimum_stock' => 30, 'maximum_stock' => 250, 'unit' => 'Pack'],
            ['name' => 'Cloud 9 25g', 'category_id' => 9, 'supplier_id' => 2, 'cost_price' => 10.00, 'selling_price' => 14.00, 'current_stock' => 140, 'minimum_stock' => 30, 'maximum_stock' => 250, 'unit' => 'Pack'],
            ['name' => 'M&M Peanut 45g', 'category_id' => 9, 'supplier_id' => 1, 'cost_price' => 38.00, 'selling_price' => 50.00, 'current_stock' => 50, 'minimum_stock' => 10, 'maximum_stock' => 100, 'unit' => 'Pack'],
            ['name' => 'Kopiko Candy 50g', 'category_id' => 9, 'supplier_id' => 2, 'cost_price' => 12.00, 'selling_price' => 16.00, 'current_stock' => 80, 'minimum_stock' => 20, 'maximum_stock' => 150, 'unit' => 'Pack'],
            ['name' => 'Chiclets 20g', 'category_id' => 9, 'supplier_id' => 2, 'cost_price' => 5.00, 'selling_price' => 7.00, 'current_stock' => 200, 'minimum_stock' => 40, 'maximum_stock' => 300, 'unit' => 'Pack'],
            ['name' => 'Snowbear 20g', 'category_id' => 9, 'supplier_id' => 2, 'cost_price' => 5.00, 'selling_price' => 7.00, 'current_stock' => 220, 'minimum_stock' => 40, 'maximum_stock' => 300, 'unit' => 'Pack'],

            // Personal Care (category_id = 11)
            ['name' => 'Safeguard Soap 90g', 'category_id' => 11, 'supplier_id' => 6, 'cost_price' => 28.00, 'selling_price' => 38.00, 'current_stock' => 80, 'minimum_stock' => 20, 'maximum_stock' => 150, 'unit' => 'Bar'],
            ['name' => 'Colgate Toothpaste 100g', 'category_id' => 11, 'supplier_id' => 5, 'cost_price' => 32.00, 'selling_price' => 45.00, 'current_stock' => 60, 'minimum_stock' => 15, 'maximum_stock' => 120, 'unit' => 'Tube'],
            ['name' => 'Rejoice Shampoo 10ml', 'category_id' => 11, 'supplier_id' => 5, 'cost_price' => 7.00, 'selling_price' => 10.00, 'current_stock' => 300, 'minimum_stock' => 50, 'maximum_stock' => 500, 'unit' => 'Sachet'],
            ['name' => 'Pantene Conditioner 10ml', 'category_id' => 11, 'supplier_id' => 5, 'cost_price' => 7.00, 'selling_price' => 10.00, 'current_stock' => 250, 'minimum_stock' => 50, 'maximum_stock' => 400, 'unit' => 'Sachet'],

            // Rice & Grains (category_id = 14)
            ['name' => 'Sinandomeng Rice 1kg', 'category_id' => 14, 'supplier_id' => 3, 'cost_price' => 48.00, 'selling_price' => 58.00, 'current_stock' => 50, 'minimum_stock' => 10, 'maximum_stock' => 100, 'unit' => 'Kg'],
            ['name' => 'Sinandomeng Rice 5kg', 'category_id' => 14, 'supplier_id' => 3, 'cost_price' => 235.00, 'selling_price' => 285.00, 'current_stock' => 20, 'minimum_stock' => 5, 'maximum_stock' => 40, 'unit' => 'Sack'],
            ['name' => 'Sinandomeng Rice 25kg', 'category_id' => 14, 'supplier_id' => 3, 'cost_price' => 1120.00, 'selling_price' => 1320.00, 'current_stock' => 8, 'minimum_stock' => 2, 'maximum_stock' => 15, 'unit' => 'Sack'],

            // Condiments (category_id = 15)
            ['name' => 'Jufran Banana Catsup 320ml', 'category_id' => 15, 'supplier_id' => 4, 'cost_price' => 20.00, 'selling_price' => 27.00, 'current_stock' => 60, 'minimum_stock' => 15, 'maximum_stock' => 100, 'unit' => 'Bottle'],
            ['name' => 'Lady Choice Mayonnaise 220ml', 'category_id' => 15, 'supplier_id' => 6, 'cost_price' => 42.00, 'selling_price' => 55.00, 'current_stock' => 35, 'minimum_stock' => 10, 'maximum_stock' => 70, 'unit' => 'Bottle'],
            ['name' => 'Best Foods Mayo 220ml', 'category_id' => 15, 'supplier_id' => 6, 'cost_price' => 48.00, 'selling_price' => 62.00, 'current_stock' => 25, 'minimum_stock' => 8, 'maximum_stock' => 50, 'unit' => 'Bottle'],

            // Alcoholic Drinks (category_id = 16)
            ['name' => 'Red Horse Beer 330ml', 'category_id' => 16, 'supplier_id' => 3, 'cost_price' => 28.00, 'selling_price' => 38.00, 'current_stock' => 120, 'minimum_stock' => 30, 'maximum_stock' => 200, 'unit' => 'Bottle'],
            ['name' => 'San Miguel Pale Pilsen 330ml', 'category_id' => 16, 'supplier_id' => 3, 'cost_price' => 24.00, 'selling_price' => 33.00, 'current_stock' => 100, 'minimum_stock' => 25, 'maximum_stock' => 180, 'unit' => 'Bottle'],
            ['name' => 'San Miguel Light 330ml', 'category_id' => 16, 'supplier_id' => 3, 'cost_price' => 25.00, 'selling_price' => 34.00, 'current_stock' => 80, 'minimum_stock' => 20, 'maximum_stock' => 150, 'unit' => 'Bottle'],
            ['name' => 'GSM Blue Gin 350ml', 'category_id' => 16, 'supplier_id' => 3, 'cost_price' => 45.00, 'selling_price' => 60.00, 'current_stock' => 40, 'minimum_stock' => 10, 'maximum_stock' => 80, 'unit' => 'Bottle'],
            ['name' => 'Emperador Light 750ml', 'category_id' => 16, 'supplier_id' => 3, 'cost_price' => 110.00, 'selling_price' => 140.00, 'current_stock' => 25, 'minimum_stock' => 5, 'maximum_stock' => 50, 'unit' => 'Bottle'],
        ];

        $skuIndex = 1;
        foreach ($products as $p) {
            $slug = str()->slug($p['name']);
            $p['slug'] = $slug;
            $p['sku'] = 'MM-' . str_pad($skuIndex, 4, '0', STR_PAD_LEFT);
            $p['barcode'] = '480' . str_pad(mt_rand(10000000, 99999999), 8, '0', STR_PAD_LEFT);
            $p['is_active'] = true;
            $p['description'] = $p['name'];
            Product::create($p);
            $skuIndex++;
        }
    }
}
