<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('app:hang-ngay')->dailyAt('05:30')->withoutOverlapping();
