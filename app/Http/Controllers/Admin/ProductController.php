<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Category;
use App\Models\Supplier;
use App\Services\ProductImageFetcher;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
class ProductController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->string('q', '')->toString());
        $status = trim((string) $request->string('status', '')->toString());

        $products = Product::with('category', 'supplier')->orderBy('name');

        if ($search !== '') {
            $products->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhereHas('category', fn ($c) => $c->where('name', 'like', "%{$search}%"));
            });
        }

        if ($status !== '') {
            if ($status === 'out') {
                $products->where('current_stock', '<=', 0);
            } elseif ($status === 'critical') {
                $products->where('current_stock', '>', 0)
                    ->whereRaw('current_stock <= GREATEST(1, CEIL(minimum_stock * 0.5))');
            } elseif ($status === 'low') {
                $products->where('current_stock', '>', 0)
                    ->whereRaw('current_stock > GREATEST(1, CEIL(minimum_stock * 0.5))')
                    ->whereColumn('current_stock', '<=', 'minimum_stock');
            } elseif ($status === 'in') {
                $products->whereColumn('current_stock', '>', 'minimum_stock');
            }
        }

        $products = $products->paginate(15)->withQueryString();

        // For the Add Product popup modal.
        $categories = Category::where('is_active', true)->orderBy('name')->get();

        $brands = \App\Models\Brand::where('is_active', true)->orderBy('name')->get();
        return view('admin.products.index', compact('products', 'search', 'status', 'categories', 'brands'));
    }
    public function create() { $categories = Category::where('is_active', true)->orderBy('name')->get(); return view('admin.products.create', compact('categories')); }
    public function store(Request $request, ProductImageFetcher $fetcher)
    {
        // First Update: the basic product is Name + Barcode + Brand + Category +
        // Description only. Cost/selling price, unit, stock levels and supplier
        // are NO LONGER part of product creation (stock/supplier come from
        // Stock-In later). Those DB columns stay — they are still used by POS,
        // reports and forecasting.
        $data = $request->validate([
            'name' => 'required|string|max:200',
            'barcode' => 'nullable|string|max:50|unique:products,barcode',
            'brand_id' => 'required|string|max:20',
            'new_brand' => 'nullable|string|max:100',
            'description' => 'nullable|string',
            'category_id' => 'required|string|max:20',
            'new_category' => 'nullable|string|max:100',
            'image' => 'nullable|url',
        ]);
        $data['category_id'] = $this->resolveCategoryId($request);
        $data['brand'] = $this->resolveBrandName($request);
        // Keep slug/SKU unique even if two products share the same name
        // (e.g. the test product may already exist from earlier runs).
        $slug = Str::slug($data['name']);
        $baseSlug = $slug;
        $i = 2;
        while (Product::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $i++;
        }
        $data['slug'] = $slug;
        $sku = $data['barcode'] ?? Str::slug($data['name']);
        $baseSku = $sku;
        $i = 2;
        while (Product::where('sku', $sku)->exists()) {
            $sku = $baseSku . '-' . $i++;
        }
        $data['sku'] = $sku;
        $data['is_active'] = $request->boolean('is_active', true);
        $data['image'] = $data['image'] ?? null;
        $product = Product::create($data);
        if (!$product->image) {
            try {
                $url = $fetcher->fetchByName($product->name);
                if ($url) $product->update(['image' => $url]);
            } catch (\Exception $e) {}
        }
        \App\Models\AuditLog::create([
            'event' => 'created',
            'subject_type' => 'product',
            'subject_id' => $product->id,
            'subject_name' => $product->name,
            'changes' => $product->only(['name','barcode','brand','category_id','description','slug','sku']),
            'user_id' => auth()->id(),
        ]);
        return redirect()->route('admin.products.index')->with('success', 'Product created');
    }
    /** Product History — what products were added to the list, with timestamps. */
    public function history(Request $request)
    {
        $search = trim((string) $request->string('q', '')->toString());
        $products = Product::with('category')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('brand', 'like', "%{$search}%"))
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(30)->withQueryString();
        return view('admin.products.history', compact('products', 'search'));
    }

    public function show(Product $product) { $product->load('category', 'supplier', 'forecasts.results'); return view('admin.products.show', compact('product')); }
    public function edit(Product $product) { $categories = Category::where('is_active', true)->orderBy('name')->get(); return view('admin.products.edit', compact('product', 'categories')); }
    public function update(Request $request, Product $product)
    {
        // Same basic structure as store(). Fields that were removed from the
        // form are simply absent from $data, so their existing DB values are
        // never overwritten.
        $data = $request->validate([
            'name' => 'required|string|max:200',
            'barcode' => 'nullable|string|max:50|unique:products,barcode,' . $product->id,
            'brand_id' => 'required|string|max:20',
            'new_brand' => 'nullable|string|max:100',
            'description' => 'nullable|string',
            'category_id' => 'required|string|max:20',
            'new_category' => 'nullable|string|max:100',
            'is_active' => 'boolean',
        ]);
        $data['category_id'] = $this->resolveCategoryId($request);
        $data['brand'] = $this->resolveBrandName($request);
        $original = $product->getRawOriginal();
        $slug = Str::slug($data['name']);
        $baseSlug = $slug;
        $i = 2;
        while (Product::where('slug', $slug)->where('id', '!=', $product->id)->exists()) {
            $slug = $baseSlug . '-' . $i++;
        }
        $data['slug'] = $slug;
        $sku = $data['barcode'] ?? $product->sku;
        $baseSku = $sku;
        $i = 2;
        while (Product::where('sku', $sku)->where('id', '!=', $product->id)->exists()) {
            $sku = $baseSku . '-' . $i++;
        }
        $data['sku'] = $sku;
        $product->update($data);
        $changes = [];
        foreach ($product->getChanges() as $field => $to) {
            if ($field === 'updated_at') continue;
            $changes[$field] = ['from' => $original[$field] ?? null, 'to' => $to];
        }
        if (count($changes)) {
            \App\Models\AuditLog::create([
                'event' => 'updated',
                'subject_type' => 'product',
                'subject_id' => $product->id,
                'subject_name' => $product->name,
                'changes' => $changes,
                'user_id' => auth()->id(),
            ]);
        }
        return redirect()->route('admin.products.index')->with('success', 'Product updated');
    }

    /**
     * Category select accepts either a real category id, or the sentinel
     * "__other__" ("Not Registered / Other Category") plus a typed name —
     * in that case the category is looked up case-insensitively and created
     * only if it truly does not exist yet, so an incorrect category is never
     * forced on the product.
     */
    private function resolveCategoryId(Request $request): int
    {
        $raw = (string) $request->input('category_id');

        if ($raw === '__other__') {
            $name = trim((string) $request->input('new_category'));
            if ($name === '') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'new_category' => 'Enter a name for the new category.',
                ]);
            }
            $category = Category::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()
                ?: Category::create(['name' => $name, 'slug' => Str::slug($name), 'is_active' => true]);

            return $category->id;
        }

        $category = Category::find($raw);
        if (!$category) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'category_id' => 'Please select a valid category.',
            ]);
        }

        return $category->id;
    }

    /**
     * Brand select accepts either a real brand id, or "__other__" plus a typed
     * name — looked up case-insensitively, created only if it doesn't exist.
     */
    private function resolveBrandName(Request $request): string
    {
        $raw = (string) $request->input('brand_id');

        if ($raw === '__other__') {
            $name = trim((string) $request->input('new_brand'));
            if ($name === '') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'new_brand' => 'Enter a name for the new brand.',
                ]);
            }
            $brand = \App\Models\Brand::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()
                ?: \App\Models\Brand::create(['name' => $name, 'is_active' => true]);

            return $brand->name;
        }

        $brand = \App\Models\Brand::find($raw);
        if (!$brand) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'brand_id' => 'Please select a valid brand.',
            ]);
        }

        return $brand->name;
    }
    public function destroy(Product $product) { $wasActive = $product->is_active; $product->update(['is_active' => false]); \App\Models\AuditLog::create(['event' => 'deleted', 'subject_type' => 'product', 'subject_id' => $product->id, 'subject_name' => $product->name, 'changes' => ['is_active' => ['from' => $wasActive, 'to' => false], 'note' => 'deactivated (not hard-deleted)'], 'user_id' => auth()->id()]); return redirect()->route('admin.products.index')->with('success', 'Product deactivated'); }

    public function fetchImages(ProductImageFetcher $fetcher)
    {
        $products = Product::where(function ($q) {
            $q->whereNull('image')->orWhere('image', '');
        })->get();

        $fetched = 0;
        foreach ($products as $product) {
            $url = $fetcher->fetchByName($product->name);
            if ($url) {
                $product->update(['image' => $url]);
                $fetched++;
            }
        }

        return redirect()->route('admin.products.index')
            ->with('success', "Fetched images for {$fetched} product(s). " . ($products->count() - $fetched) . " had no image found.");
    }

    public function fetchImage(Request $request, ProductImageFetcher $fetcher)
    {
        $request->validate(['name' => 'nullable|string|max:200', 'barcode' => 'nullable|string|max:50']);
        $name = $request->input('name');
        $barcode = $request->input('barcode');

        if (!$name && $barcode) {
            $resolved = $this->nameFromBarcode($barcode);
            if ($resolved) $name = $resolved;
        }

        if (!$name) return response()->json(['error' => 'Name or barcode required'], 422);

        $url = $fetcher->fetchByName($name);
        if (!$url) return response()->json(['error' => 'No image found'], 404);

        return response()->json(['image' => $url]);
    }

    private function nameFromBarcode(string $barcode): ?string
    {
        try {
            $ctx = stream_context_create(['http' => ['timeout' => 5, 'method' => 'GET', 'header' => "User-Agent: MiniMart/1.0\r\n"]]);
            $resp = @file_get_contents("https://world.openfoodfacts.org/api/v2/product/{$barcode}.json", false, $ctx);
            if (!$resp) return null;
            $data = json_decode($resp);
            if (!$data || !($data->status ?? 0)) return null;
            return $data->product->product_name ?? $data->product->product_name_en ?? null;
        } catch (\Exception $e) {}
        return null;
    }
}
