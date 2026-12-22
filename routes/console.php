<?php

use Illuminate\Support\Facades\Schedule;

// Run `php artisan schedule:run` every minute (cron on Linux, Task Scheduler on Windows).
Schedule::command('app:backup')->dailyAt('02:00')->withoutOverlapping()->onOneServer();

// Housekeeping for the database-backed session, cache and failed-job tables.
Schedule::command('auth:clear-resets')->daily();
Schedule::command('queue:prune-failed --hours=720')->daily();
