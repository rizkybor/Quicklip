<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('quicklip:prune-sources')->hourly();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('quicklip:sync-publications')->everyMinute();
