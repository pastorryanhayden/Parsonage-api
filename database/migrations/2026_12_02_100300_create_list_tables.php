<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Groceries, per-person ("Molly needs from the store"), event (a birthday party) and other lists.
        Schema::create('lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('kind')->default('groceries'); // groceries, person, event, other
            $table->foreignId('owner_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('list_id')->constrained('lists')->cascadeOnDelete();
            $table->foreignId('grocery_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->nullable()->constrained()->nullOnDelete(); // null = either store
            $table->decimal('qty', 10, 3)->nullable();
            $table->string('unit')->nullable();
            $table->string('note')->nullable();
            $table->string('status')->default('needed'); // needed, pantry_check, in_cart
            $table->string('source')->default('manual'); // plan, manual, alexa, claude, siri
            $table->foreignId('added_by_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('checked_by_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->index(['household_id', 'store_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('list_items');
        Schema::dropIfExists('lists');
    }
};
