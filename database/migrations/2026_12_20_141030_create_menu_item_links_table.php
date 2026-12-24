<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_item_links', function (Blueprint $table): void {
            $table->foreignId('item_id')->constrained('menu_items')->cascadeOnDelete();
            $table->string('column_key', 40);
            $table->foreignId('source_item_id')->constrained('menu_items')->restrictOnDelete();
            $table->primary(['item_id', 'column_key']);
            $table->index('source_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_item_links');
    }
};
