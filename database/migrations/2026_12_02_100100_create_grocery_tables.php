<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('sort')->default(0);
            $table->string('walk_from')->default('front'); // front or back
            $table->timestamps();
        });

        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // The heart of it: an item remembers its store, section and staple flag.
        Schema::create('grocery_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->foreignId('default_store_id')->nullable()->constrained('stores')->nullOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_staple')->default(false);
            $table->json('aliases')->nullable();
            $table->timestamps();

            $table->unique(['household_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grocery_items');
        Schema::dropIfExists('sections');
        Schema::dropIfExists('stores');
    }
};
