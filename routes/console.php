<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('servers:monitor')->everyMinute()->withoutOverlapping();
Schedule::command('tasks:send-reminders')->everyMinute()->withoutOverlapping();
Schedule::command('ssl:monitor')->everyMinute()->withoutOverlapping();
Schedule::command('sites:monitor')->everyMinute()->withoutOverlapping();
Schedule::command('databases:monitor FAST')->everyMinute()->withoutOverlapping();
Schedule::command('databases:monitor PERFORMANCE')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('databases:monitor MAINTENANCE')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('files:dispatch')->everyMinute()->withoutOverlapping();
// Run `php artisan database:tunnels:manage` under the existing service supervisor for persistent SSH tunnels.
// Run `php artisan tunnels:manage` under the service supervisor for centralized managed tunnels.
