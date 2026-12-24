<?php

namespace App\Http\Requests;

use App\Models\Menu;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveRoleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->name)) {
            $this->merge(['name' => str($this->name)->squish()->ucfirst()->toString()]);
        }
    }

    public function authorize(): bool
    {
        $role = $this->route('role');

        return ! $role?->isSystem() || ($role->id === Role::MEMBER && $this->user()->isAdmin()
            && $this->input('name', $role->name) === $role->name
            && $this->input('description', $role->description) === $role->description);
    }

    public function rules(): array
    {
        $role = $this->route('role');
        $rules = [
            'permissions' => ['sometimes', 'array', 'list'],
            'permissions.*' => ['string', 'distinct', Rule::in($this->user()->role->grants())],
            'scopes' => ['sometimes', 'array'],
            'scopes.*' => ['array:'.implode(',', Role::SCOPED_ACTIONS)],
            'scopes.*.*' => ['required', 'string', Rule::in(['all', 'own'])],
            'column_access' => ['sometimes', 'array'],
            'column_access.*' => ['array'],
            'column_access.*.*' => ['required', 'string', Rule::in(array_keys(Role::COLUMN_MODES))],
            'original_columns' => ['sometimes', 'array'],
            'original_columns.*' => ['string', 'size:64'],
        ];

        if (! $role?->isSystem()) {
            $rules['name'] = ['required', 'string', 'max:60', Rule::unique('roles')->ignore($role)];
            $rules['description'] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $permissions = $this->input('permissions', []);
            if (array_diff_key($this->input('column_access', []), Menu::catalog()->all())) {
                $validator->errors()->add('column_access', 'Menu untuk hak akses kolom tidak dikenal.');
            }
            if (array_diff_key($this->input('scopes', []), Menu::catalog()->all())) {
                $validator->errors()->add('scopes', 'Menu untuk cakupan data tidak dikenal.');
            }
            foreach ($permissions as $permission) {
                [, $menu] = explode('-', $permission, 2);
                if (! in_array('view-'.$menu, $permissions, true)) {
                    $validator->errors()->add('permissions', 'Aktifkan Lihat untuk menu '.Menu::catalog()->get($menu)->name.' terlebih dahulu.');
                    break;
                }
            }
        }];
    }

    public function roleAttributes(): array
    {
        $data = $this->safe()->except(['scopes', 'column_access', 'original_columns']) + ['permissions' => []];
        $role = $this->route('role') ?? new Role;
        $scopes = [];
        $columns = [];
        foreach (Menu::catalog() as $key => $menu) {
            $actions = array_filter($menu->actions(), fn (string $action): bool => in_array($action.'-'.$key, $data['permissions'], true));
            $limits = $role->resolveScopes($menu, $actions, $this->validated('scopes.'.$key, []), $this->user());
            if ($limits) {
                $scopes[$key] = $limits;
            }
            $requested = $this->validated('column_access.'.$key, []);
            $role->checkColumnVersion($menu, $this->validated('original_columns.'.$key));
            if ($requested && ! $this->user()->isAdmin()) {
                abort_unless(in_array('view-'.$key, $this->user()->role->grants(), true), 403);
            }
            $access = $role->resolveColumnAccess($menu, $requested, $actions, $this->user());
            if ($access) {
                $columns[$key] = $access;
            }
        }

        return $data + ['data_scopes' => $scopes ?: null, 'column_access' => $columns ?: null];
    }
}
