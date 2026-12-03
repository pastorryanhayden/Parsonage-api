<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->text('reminder_phone')->nullable();
            $table->boolean('reminder_sms')->default(false);
            $table->timestamp('reminder_sms_opted_in_at')->nullable();
            $table->boolean('reminder_email')->default(false);
            $table->unsignedSmallInteger('reminder_minutes')->default(30);
        });

        Schema::create('calendar_reminder_deliveries', function (Blueprint $table) {
            $table->char('key', 64)->primary();
            $table->foreignId('membership_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_reminder_deliveries');
        Schema::table('memberships', fn (Blueprint $table) => $table->dropColumn([
            'reminder_phone', 'reminder_sms', 'reminder_sms_opted_in_at', 'reminder_email', 'reminder_minutes',
        ]));
    }
};
