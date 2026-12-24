<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveRoleRequest;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function index(): View
    {
        return view('roles.index', ['roles' => Role::withCount('users')->orderBy('id')->paginate(12)]);
    }

    public function create(): View
    {
        return view('roles.form', ['role' => new Role(['permissions' => Role::DEFAULT_PERMISSIONS])]);
    }

    public function store(SaveRoleRequest $request): RedirectResponse
    {
        Role::create($request->roleAttributes());

        return to_route('admin.roles.index')->with('success', 'Role berhasil dibuat.');
    }

    public function edit(Role $role): View
    {
        return view('roles.form', compact('role'));
    }

    public function update(SaveRoleRequest $request, Role $role): RedirectResponse
    {
        $role->update($request->roleAttributes());

        return to_route('admin.roles.index')->with('success', 'Role berhasil diperbarui.');
    }

    public function destroy(Role $role): RedirectResponse
    {
        abort_if($role->isSystem(), 403);

        if ($role->users()->exists()) {
            return back()->withErrors(['role' => 'Pindahkan pengguna ke role lain sebelum menghapus role ini.']);
        }

        $role->delete();

        return to_route('admin.roles.index')->with('success', 'Role berhasil dihapus.');
    }
}
