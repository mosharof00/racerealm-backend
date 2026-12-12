<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('events:send-reminders')->hourly();
Schedule::command('events:recreate-recurring')->daily();
