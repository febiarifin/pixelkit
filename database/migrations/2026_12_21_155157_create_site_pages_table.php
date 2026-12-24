<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 120);
            $table->string('slug', 100)->unique();
            $table->text('summary')->nullable();
            $table->json('appearance');
            $table->json('blocks');
            $table->string('audience', 12)->default('members');
            $table->boolean('published')->default(false);
            $table->boolean('show_nav')->default(false);
            $table->timestamps();
        });
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->json('preferences')->nullable();
            $table->foreignId('homepage_id')->nullable()->constrained('site_pages')->nullOnDelete();
        });

        $name = 'Page Generator';
        for ($i = 2; DB::table('menus')->where('name', $name)->exists(); $i++) {
            $name = 'Page Generator '.$i;
        }
        DB::table('menus')->insert([
            'system_key' => 'pages', 'name' => $name, 'icon' => 'file-lines',
            'section' => 'administration', 'sort_order' => 35,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('roles')->whereNotNull('permissions')->orderBy('id')->each(function (object $role): void {
            $permissions = array_diff(json_decode($role->permissions, true), ['view-pages', 'create-pages', 'edit-pages', 'delete-pages']);
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values($permissions))]);
        });
        DB::table('menus')->where('system_key', 'pages')->delete();
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('homepage_id');
            $table->dropColumn('preferences');
        });
        Schema::dropIfExists('site_pages');
    }
};
