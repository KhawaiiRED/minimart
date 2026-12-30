<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
class UserController extends Controller
{
    public function index() { $users = User::orderBy('name')->paginate(15); return view('admin.users.index', compact('users')); }
    public function create() { return view('admin.users.create'); }
    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'email' => 'required|email|max:100|unique:users', 'password' => 'required|string|min:8', 'role' => 'required|string|in:admin,cashier', 'phone' => 'nullable|string|max:20']);
        $data['password'] = bcrypt($data['password']);
        $data['is_active'] = $request->boolean('is_active', true);
        User::create($data);
        return redirect()->route('admin.users.index')->with('success', 'User created');
    }
    public function edit(User $user) { return view('admin.users.edit', compact('user')); }
    public function update(Request $request, User $user)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'email' => 'required|email|max:100|unique:users,email,'.$user->id, 'role' => 'required|string|in:admin,cashier', 'phone' => 'nullable|string|max:20', 'is_active' => 'boolean']);
        if ($request->filled('password')) { $request->validate(['password' => 'string|min:8']); $data['password'] = bcrypt($request->password); }
        $user->update($data);
        return redirect()->route('admin.users.index')->with('success', 'User updated');
    }
    public function destroy(User $user) { $user->update(['is_active' => false]); return redirect()->route('admin.users.index')->with('success', 'User deactivated'); }
    public function show(User $user) { return redirect()->route('admin.users.edit', $user); }
}
