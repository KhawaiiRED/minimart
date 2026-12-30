<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
class CategoryController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->string('q', '')->toString());
        $categories = Category::withCount('products')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')->paginate(10)->withQueryString();
        return view('admin.categories.index', compact('categories', 'search'));
    }
    public function create() { return view('admin.categories.create'); }
    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:100|unique:categories', 'description' => 'nullable|string']);
        $data['slug'] = Str::slug($data['name']);
        $data['is_active'] = $request->boolean('is_active', true);
        Category::create($data);
        return redirect()->route('admin.categories.index')->with('success', 'Category created');
    }
    public function edit(Category $category) { return view('admin.categories.edit', compact('category')); }
    public function update(Request $request, Category $category)
    {
        $data = $request->validate(['name' => 'required|string|max:100|unique:categories,name,'.$category->id, 'description' => 'nullable|string']);
        $data['slug'] = Str::slug($data['name']);
        $data['is_active'] = $request->boolean('is_active', true);
        $category->update($data);
        return redirect()->route('admin.categories.index')->with('success', 'Category updated');
    }
    public function destroy(Category $category)
    {
        if ($category->products()->count() > 0) return back()->with('error', 'Has products');
        $category->delete();
        return redirect()->route('admin.categories.index')->with('success', 'Deleted');
    }
    public function show(Category $category) { return redirect()->route('admin.categories.edit', $category); }
}
