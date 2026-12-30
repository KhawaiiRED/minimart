<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\Supplier;
use Illuminate\Http\Request;
class SupplierController extends Controller
{
    public function index() { $suppliers = Supplier::withCount('products')->orderBy('name')->paginate(10); return view('admin.suppliers.index', compact('suppliers')); }
    public function create() { return view('admin.suppliers.create'); }
    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'contact_person' => 'nullable|string|max:100', 'email' => 'nullable|email|max:100', 'phone' => 'nullable|string|max:20', 'address' => 'nullable|string']);
        $data['is_active'] = $request->boolean('is_active', true);
        Supplier::create($data);
        return redirect()->route('admin.suppliers.index')->with('success', 'Supplier created');
    }
    public function edit(Supplier $supplier) { return view('admin.suppliers.edit', compact('supplier')); }
    public function update(Request $request, Supplier $supplier)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'contact_person' => 'nullable|string|max:100', 'email' => 'nullable|email|max:100', 'phone' => 'nullable|string|max:20', 'address' => 'nullable|string']);
        $data['is_active'] = $request->boolean('is_active', true);
        $supplier->update($data);
        return redirect()->route('admin.suppliers.index')->with('success', 'Supplier updated');
    }
    public function destroy(Supplier $supplier) { $supplier->delete(); return redirect()->route('admin.suppliers.index')->with('success', 'Deleted'); }
    public function show(Supplier $supplier) { return redirect()->route('admin.suppliers.edit', $supplier); }
}
