<?php

use Illuminate\Support\Facades\Schedule;

// Outside calendars (school, sports, Cozi during the switch) refresh every hour.
Schedule::command('parsonage:sync-calendars')->hourly()->withoutOverlapping();
Schedule::command('parsonage:send-calendar-reminders')->everyMinute()->withoutOverlapping(5);
