<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('exams:auto-submit')
    ->everyMinute()
    ->withoutOverlapping(10);
