<?php

use Illuminate\Foundation\Inspiring;
use App\Models\MyMoneyConnection;
use App\Services\MyMoney\MyMoneySync;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Retries anything MyMoney missed, e.g. while it was offline. Needs the server's cron to run
// `php artisan schedule:run` every minute; without it, the next change in the shop retries instead.
Schedule::call(function (MyMoneySync $sync) {
    MyMoneyConnection::each(fn ($connection) => rescue(fn () => $sync->run($connection)));
})->hourly()->name('my-money-sync')->withoutOverlapping();
