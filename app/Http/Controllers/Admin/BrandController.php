<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
class BrandController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->string('q', '')->toString());
        $brands = Brand::withCount('products')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')->paginate(10)->withQueryString();
        return view('admin.brands.index', compact('brands', 'search'));
    }
    public function create() { return view('admin.brands.create'); }
    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:100|unique:brands', 'description' => 'nullable|string']);
        $data['is_active'] = $request->boolean('is_active', true);
        Brand::create($data);
        return redirect()->route('admin.brands.index')->with('success', 'Brand created');
    }
    public function edit(Brand $brand) { return view('admin.brands.edit', compact('brand')); }
    public function update(Request $request, Brand $brand)
    {
        $data = $request->validate(['name' => 'required|string|max:100|unique:brands,name,'.$brand->id, 'description' => 'nullable|string']);
        $data['is_active'] = $request->boolean('is_active', true);
        $brand->update($data);
        return redirect()->route('admin.brands.index')->with('success', 'Brand updated');
    }
    public function destroy(Brand $brand)
    {
        if ($brand->products()->count() > 0) return back()->with('error', 'Has products');
        $brand->delete();
        return redirect()->route('admin.brands.index')->with('success', 'Deleted');
    }
    public function show(Brand $brand) { return redirect()->route('admin.brands.edit', $brand); }
}
