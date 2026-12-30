<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\ProductImageFetcher;
use Illuminate\Console\Command;

class FetchProductImages extends Command
{
    protected $signature = 'products:fetch-images';
    protected $description = 'Fetch product images for products missing one';

    public function handle(ProductImageFetcher $fetcher)
    {
        $products = Product::where(function ($q) {
            $q->whereNull('image')->orWhere('image', '');
        })->get();

        if ($products->isEmpty()) {
            $this->info('No products without images found.');
            return;
        }

        $this->info("Processing {$products->count()} product(s)...");
        $fetched = 0;

        foreach ($products as $product) {
            $this->line("  [{$product->barcode}] {$product->name}...");
            $url = $fetcher->fetchByName($product->name);
            if ($url) {
                $product->update(['image' => $url]);
                $fetched++;
                $this->info("    ✓ image set");
            } else {
                $this->warn("    ✗ no image found");
            }
        }

        $this->info("Done. Fetched images for {$fetched} / {$products->count()} product(s).");
    }
}
