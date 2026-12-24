<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menus', function (Blueprint $table): void {
            $table->json('table_columns')->nullable();
            $table->unsignedSmallInteger('per_page')->default(12);
            $table->string('table_order', 16)->default('latest');
        });

        Schema::table('menu_items', function (Blueprint $table): void {
            $table->json('field_values')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table): void {
            $table->dropColumn('field_values');
        });

        Schema::table('menus', function (Blueprint $table): void {
            $table->dropColumn(['table_columns', 'per_page', 'table_order']);
        });
    }
};
