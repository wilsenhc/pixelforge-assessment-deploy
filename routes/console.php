<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Delivery is not guaranteed, so anything still in flight is re-read every
// minute. This is the backstop for dropped webhooks and [slow] generations.
Schedule::command('pixelforge:poll')
    ->everyMinute()
    ->withoutOverlapping();

// A generation that never reached the provider is retried, and eventually
// failed, so its hold can never be stranded.
Schedule::command('pixelforge:reap')
    ->everyFiveMinutes()
    ->withoutOverlapping();
