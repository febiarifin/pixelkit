<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table): void {
            $table->id();
            $table->string('system_key', 32)->nullable()->unique();
            $table->string('name', 60)->unique();
            $table->string('slug', 80)->nullable()->unique();
            $table->string('section', 24);
            $table->string('icon', 40);
            $table->unsignedSmallInteger('sort_order')->default(10);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        foreach ([
            ['dashboard', 'Dashboard', 'workspace', 'chart-pie', 10],
            ['users', 'Pengguna', 'administration', 'users', 10],
            ['roles', 'Role & akses', 'administration', 'shield-halved', 20],
            ['menus', 'Manajemen menu', 'administration', 'list-ul', 30],
            ['settings', 'Pengaturan situs', 'administration', 'sliders', 40],
            ['profile', 'Profil saya', 'account', 'user', 10],
        ] as [$key, $name, $section, $icon, $order]) {
            DB::table('menus')->insert([
                'system_key' => $key, 'name' => $name, 'section' => $section,
                'icon' => $icon, 'sort_order' => $order, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('roles')->whereNotNull('permissions')->orderBy('id')->each(function (object $role): void {
            $permissions = array_filter(json_decode($role->permissions, true), static fn (string $key): bool => ! preg_match('/^(view|create|edit|delete)-(menus|menu-[0-9]+)$/', $key));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values($permissions))]);
        });

        Schema::dropIfExists('menus');
    }
};
