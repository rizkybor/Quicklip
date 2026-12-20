<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('quicklip:prune-sources')->hourly();
Schedule::command('quicklip:sync-publications')->everyMinute();
