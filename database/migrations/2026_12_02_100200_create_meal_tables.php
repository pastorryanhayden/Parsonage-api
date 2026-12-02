<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('kind')->default('full'); // full or quick (Chick-fil-a, bagel pizzas)
            $table->unsignedInteger('servings')->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->text('notes')->nullable();
            $table->json('tags')->nullable();
            $table->timestamps();
        });

        Schema::create('recipe_ingredients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipe_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grocery_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('qty', 10, 3)->nullable();
            $table->string('unit')->nullable();
            $table->string('note')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('meal_plan_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('meal')->default('dinner');
            $table->foreignId('recipe_id')->nullable()->constrained()->nullOnDelete();
            $table->string('text')->nullable(); // "leftovers", "at church"
            $table->unsignedInteger('servings')->nullable();
            $table->timestamps();

            $table->unique(['household_id', 'date', 'meal']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_plan_entries');
        Schema::dropIfExists('recipe_ingredients');
        Schema::dropIfExists('recipes');
    }
};
