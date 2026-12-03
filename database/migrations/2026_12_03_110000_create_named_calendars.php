<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('named_calendars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->timestamps();
            $table->unique(['household_id', 'name']);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('named_calendar_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unique(['named_calendar_id', 'external_uid']);
        });
        Schema::table('ical_feeds', function (Blueprint $table) {
            $table->foreignId('named_calendar_id')->nullable()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ical_feeds', fn (Blueprint $table) => $table->dropConstrainedForeignId('named_calendar_id'));
        Schema::table('events', function (Blueprint $table) {
            $table->dropUnique(['named_calendar_id', 'external_uid']);
            $table->dropConstrainedForeignId('named_calendar_id');
        });
        Schema::dropIfExists('named_calendars');
    }
};
