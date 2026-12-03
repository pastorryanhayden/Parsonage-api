<?php

namespace App\Services\Calendar\Sync;

use RuntimeException;

/** A message that's safe to show the family as-is. */
class CalendarSyncFailed extends RuntimeException {}
