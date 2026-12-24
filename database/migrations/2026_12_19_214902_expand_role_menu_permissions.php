<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Keep the dashboard and personal profile available to existing accounts. */
    public function up(): void
    {
        $this->transform(fn (array $permissions): array => array_unique([
            ...$permissions, 'view-dashboard', 'view-profile', 'edit-profile',
        ]));
    }

    public function down(): void
    {
        $this->transform(fn (array $permissions): array => array_intersect(
            $permissions, ['view-users', 'view-roles', 'view-settings']
        ));
    }

    private function transform(Closure $transform): void
    {
        DB::table('roles')->where('id', '!=', 1)->eachById(function (object $role) use ($transform): void {
            $permissions = json_decode($role->permissions ?? '[]', true, flags: JSON_THROW_ON_ERROR);
            DB::table('roles')->where('id', $role->id)->update([
                'permissions' => json_encode(array_values($transform($permissions)), JSON_THROW_ON_ERROR),
            ]);
        });
    }
};
