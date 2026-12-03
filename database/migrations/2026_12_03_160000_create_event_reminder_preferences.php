<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_reminder_preferences', function (Blueprint $table) {
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained()->cascadeOnDelete();
            $table->boolean('sms');
            $table->boolean('email');
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->primary(['event_id', 'membership_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_reminder_preferences');
    }
};
