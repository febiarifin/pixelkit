<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('description')->nullable();
            $table->json('permissions')->nullable();
            $table->timestamps();
        });

        DB::table('roles')->insert([
            ['name' => 'Admin', 'description' => 'Akses penuh ke semua menu dan pengaturan situs.'],
            ['name' => 'Member', 'description' => 'Role awal untuk setiap akun yang mendaftar.'],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
