<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductApiController extends Controller
{
    public function index()
    {
        return response()->json(Product::where('is_active', true)
            ->with(['category:id,name', 'supplier:id,name'])
            ->get());
    }

    public function show(Product $product)
    {
        return response()->json($product->load(['category', 'supplier']));
    }

    public function search(string $query)
    {
        $products = Product::where('is_active', true)
            ->where(function ($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                  ->orWhere('barcode', 'like', "%{$query}%")
                  ->orWhere('sku', 'like', "%{$query}%");
            })
            ->with('category')
            ->take(20)
            ->get();
        return response()->json($products);
    }

    public function findByBarcode(Request $request, string $barcode)
    {
        $product = Product::where('is_active', true)
            ->where(function ($q) use ($barcode) {
                $q->where('barcode', $barcode);
                if (strlen($barcode) > 10) $q->orWhere('barcode', substr($barcode, 0, -1));
                if (strlen($barcode) > 11) $q->orWhere('barcode', substr($barcode, 0, -2));
                if (strlen($barcode) > 11) $q->orWhere('barcode', substr($barcode, 1));
            })
            ->with('category')
            ->first();
        if (!$product) {
            return response()->json(['error' => 'Product not found', 'scanned' => $barcode], 404);
        }
        return response()->json($product);
    }
}