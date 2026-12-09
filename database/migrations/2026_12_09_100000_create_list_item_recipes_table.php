<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which planned recipes put an item on the list ("cheese" for Tacos and
        // Lasagna), with the recipe's own wording for it ("shredded cheddar").
        Schema::create('list_item_recipes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('list_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recipe_id')->constrained()->cascadeOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['list_item_id', 'recipe_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('list_item_recipes');
    }
};
