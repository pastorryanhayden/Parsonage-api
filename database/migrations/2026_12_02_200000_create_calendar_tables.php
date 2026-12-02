<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('households', function (Blueprint $table) {
            $table->string('timezone')->default('America/Chicago')->after('name');
        });

        // Outside calendars pulled in by their iCal link (school sports, Cozi during the switch).
        Schema::create('calendar_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('url', 2048);
            $table->string('color')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamps();
        });

        // Timed events are stored in UTC. All-day events store their calendar
        // date at 00:00 UTC and are read back as that date in the family's time zone.
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->boolean('all_day')->default(false);
            $table->string('rrule')->nullable(); // RFC 5545, e.g. FREQ=WEEKLY;BYDAY=MO
            $table->json('exdates')->nullable(); // local dates (Y-m-d) skipped in a repeating event
            $table->string('location')->nullable();
            $table->text('notes')->nullable();
            $table->string('kind')->default('event'); // event, birthday, anniversary
            $table->string('source')->default('app'); // app, feed, claude, cozi
            $table->foreignId('calendar_subscription_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('external_uid')->nullable();
            $table->timestamps();

            $table->index(['household_id', 'starts_at']);
            $table->unique(['calendar_subscription_id', 'external_uid']);
        });

        // Who an event is for. No rows means it's a whole-family event.
        Schema::create('event_members', function (Blueprint $table) {
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained()->cascadeOnDelete();
            $table->primary(['event_id', 'membership_id']);
        });

        // Private .ics links: the whole family, or one person. Revoke and reissue any time.
        Schema::create('ical_feeds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->boolean('include_meals')->default(true);
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ical_feeds');
        Schema::dropIfExists('event_members');
        Schema::dropIfExists('events');
        Schema::dropIfExists('calendar_subscriptions');

        Schema::table('households', function (Blueprint $table) {
            $table->dropColumn('timezone');
        });
    }
};
