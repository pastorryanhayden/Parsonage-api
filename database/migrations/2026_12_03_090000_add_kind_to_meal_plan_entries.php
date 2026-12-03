<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meal_plan_entries', function (Blueprint $table) {
            // meal: a recipe or free text. out: no meal at home (a party, eating out),
            // with an optional note in text. Build my list skips "out" nights.
            $table->string('kind')->default('meal')->after('meal');
        });
    }

    public function down(): void
    {
        Schema::table('meal_plan_entries', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};
