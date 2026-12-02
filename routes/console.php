<?php

use Illuminate\Support\Facades\Schedule;

// Outside calendars (school, sports, Cozi during the switch) refresh every hour.
Schedule::command('parsonage:sync-calendars')->hourly()->withoutOverlapping();
