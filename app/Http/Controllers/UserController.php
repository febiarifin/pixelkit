<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveUserRequest;
use App\Models\Menu;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = is_string($request->query('q')) ? mb_substr($request->query('q'), 0, 100) : '';
        $roleId = $request->integer('role');
        $users = User::with('role')
            ->when($roleId, fn (Builder $query): Builder => $query->where('role_id', $roleId))
            ->when($search !== '', fn (Builder $query): Builder => $query->where(function (Builder $query) use ($search): void {
                $query->whereLike('name', "%{$search}%")->orWhereLike('email', "%{$search}%");
            }))
            ->latest('id')->paginate(10)->withQueryString();

        return view('users.index', compact('users', 'search', 'roleId') + ['roles' => Role::orderBy('name')->get()]);
    }

    public function create(Request $request): View
    {
        return view('users.form', [
            'user' => new User,
            'roles' => $this->assignableRoles($request->user()),
        ]);
    }

    public function store(SaveUserRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $actor = $this->lockActor($request);
            abort_unless($actor->can('create-users'), 403);
            $user = new User($request->safe()->except('role_id'));
            $this->assignRole($actor, $user, $request->integer('role_id'));
            $user->save();
        });

        return to_route('admin.users.index')->with('success', 'Pengguna berhasil ditambahkan.');
    }

    public function edit(Request $request, User $user): View
    {
        return view('users.form', ['user' => $user, 'roles' => $this->assignableRoles($request->user())]);
    }

    public function update(SaveUserRequest $request, User $user): RedirectResponse
    {
        DB::transaction(function () use ($request, $user): void {
            $actor = $this->lockActor($request);
            $user->refresh();
            abort_unless($actor->can('edit-users', $user), 403);
            $user->fill($request->safe()->only(['name', 'email']));
            $this->assignRole($actor, $user, $request->integer('role_id'));

            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }

            if ($request->filled('password')) {
                $user->password = $request->validated('password');
                $user->setRememberToken(Str::random(60));
            }

            $user->save();
        });

        return to_route('admin.users.index')->with('success', 'Pengguna berhasil diperbarui.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        DB::transaction(function () use ($request, $user): void {
            $actor = $this->lockActor($request);
            abort_unless($actor->can('delete-users', $user->refresh()), 403);
            if (Menu::catalog()->get('users')?->referencesItem($user->id)) {
                throw ValidationException::withMessages(['user' => 'Pengguna masih terhubung dengan data menu. Pindahkan atau kosongkan relasinya sebelum menghapus akun.']);
            }
            $user->delete();
        });

        return to_route('admin.users.index')->with('success', 'Pengguna berhasil dihapus.');
    }

    private function assignableRoles(User $actor): Collection
    {
        return Role::orderBy('name')->get()->filter(fn (Role $role): bool => $actor->canAssignRole($role));
    }

    private function assignRole(User $actor, User $user, int $roleId): void
    {
        $role = Role::lockForUpdate()->findOrFail($roleId);
        abort_unless($actor->canAssignRole($role), 403);
        abort_if($actor->is($user) && $actor->role_id !== $roleId, 403);
        $user->role()->associate($role);
    }

    /** Serialize account changes and recheck the actor's access after acquiring the lock. */
    private function lockActor(Request $request): User
    {
        Role::lockForUpdate()->findOrFail(Role::ADMIN);

        return User::lockForUpdate()->findOrFail($request->user()->id);
    }
}
