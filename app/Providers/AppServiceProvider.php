<?php

namespace App\Providers;

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Role;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('admin', fn (User $user): bool => $user->isAdmin());

        foreach (Menu::SYSTEM as $key => $definition) {
            foreach ($definition['actions'] as $action) {
                $permission = $action.'-'.$key;
                Gate::define($permission, fn (User $actor, User|Role|Menu|null $target = null): bool => $this->allowsSystemAction($actor, $permission, $target));
            }
        }

        foreach (array_keys(Role::ACTIONS) as $action) {
            Gate::define($action.'-menu', function (User $actor, Menu $menu, ?MenuItem $item = null) use ($action): bool {
                if ($menu->isSystem() || ! $menu->is_active || ! in_array($action.'-'.$menu->key(), $actor->role->grants(), true)) {
                    return false;
                }
                if (in_array($action, ['create', 'edit'], true) && ! $menu->canFillColumns($actor, $action === 'create')) {
                    return false;
                }
                if (! $item) {
                    return true;
                }

                return $item->getTable() === $menu->dataTable() && (int) $item->menu_id === $menu->id
                    && (! $actor->role->ownOnly($menu, $action)
                        || ($menu->ownerKey() !== null && (int) $item->getRawOriginal('user_id') === $actor->id));
            });
        }

        RateLimiter::for('login', fn (Request $request): array => [
            Limit::perMinute(30)->by($request->ip()),
            Limit::perMinute(5)->by($request->ip().'|'.strtolower(is_string($request->email) ? $request->email : '')),
        ]);
    }

    private function allowsSystemAction(User $actor, string $permission, User|Role|Menu|null $target): bool
    {
        if (! in_array($permission, $actor->role->grants(), true)) {
            return false;
        }

        if (! $target) {
            return true;
        }

        return match ($permission) {
            'edit-users' => $actor->canAssignRole($target->role),
            'delete-users' => ! $target->is($actor) && $actor->canAssignRole($target->role),
            'edit-roles' => $target->id === Role::MEMBER ? $actor->isAdmin() : $actor->canManageRole($target),
            'delete-roles' => $actor->canManageRole($target),
            'edit-menus' => ! $target->isSystem() || $actor->isAdmin(),
            'delete-menus' => ! $target->isSystem(),
            default => true,
        };
    }
}
