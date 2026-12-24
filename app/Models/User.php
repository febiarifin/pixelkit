<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = [
        'role_id' => Role::MEMBER,
    ];

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function isAdmin(): bool
    {
        return $this->role_id === Role::ADMIN;
    }

    public function canAssignRole(Role $role): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        $grants = $role->grants();
        if ($role->id === Role::ADMIN || array_diff($grants, $this->role->grants())) {
            return false;
        }

        foreach ($grants as $grant) {
            [$action, $key] = explode('-', $grant, 2);
            $menu = Menu::catalog()->get($key);
            if (($this->role->ownOnly($menu, $action) && ! $role->ownOnly($menu, $action))
                || ! $this->role->canDelegateColumns($role, $menu, $action)) {
                return false;
            }
        }

        return true;
    }

    public function canManageRole(Role $role): bool
    {
        return ! $role->isSystem() && $this->role_id !== $role->id && $this->canAssignRole($role);
    }

    /** @return list<string> */
    public function assignableMenuActions(Menu $menu, Role $role): array
    {
        if (! $this->can('edit-roles', $role)) {
            return [];
        }

        if ($this->isAdmin()) {
            return $menu->actions();
        }

        $grants = $this->role->grants();

        return array_values(array_filter($menu->actions(), fn (string $action): bool => in_array($action.'-'.$menu->key(), $grants, true)));
    }

    /** @return Collection<string, Menu> */
    public function visibleMenus(): Collection
    {
        $grants = array_fill_keys($this->role->grants(), true);

        return Menu::catalog()->filter(fn (Menu $menu, string $key): bool => $menu->is_active && isset($grants['view-'.$key]));
    }

    public function panelUrl(): string
    {
        $menus = $this->visibleMenus();

        return ($menus->get('dashboard') ?? $menus->first())?->url() ?? route('no-access');
    }

    public function initials(): string
    {
        return str($this->name)->squish()->explode(' ')->take(2)
            ->map(fn (string $part): string => mb_substr($part, 0, 1))->implode('');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role_id' => 'integer',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
