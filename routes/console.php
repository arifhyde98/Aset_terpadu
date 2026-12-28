<?php

use App\Jobs\Elabel\Dynamic\ProcessArchiveExportJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Schedule backup otomatis setiap hari pukul 00:00 WITA
Schedule::command('backup:run --only-to-disk=backups')->dailyAt('00:00');

// Schedule pembersihan berkas backup lama (> 7 hari) setiap pukul 01:00 WITA
Schedule::command('backup:clean')->dailyAt('01:00');

// R3-02: Aktivasi otomatis kontrak penerus Pemanfaatan BMD yang memasuki tanggal efektif (tanggal bisnis WITA)
Schedule::command('pemanfaatan:activate-due-successors')
    ->dailyAt('00:05')
    ->timezone(config('app.timezone', 'Asia/Makassar'))
    ->withoutOverlapping(15);

// Worker singkat khusus ekspor. Pekerjaan yang masih antre tetap memeriksa sakelar dan izin saat dieksekusi.
if (config('queue.default') === 'database') {
    Schedule::command('queue:work database --queue='.ProcessArchiveExportJob::QUEUE.' --stop-when-empty --max-time=50 --timeout=75 --tries=1 --sleep=0')
        ->everyMinute()
        ->withoutOverlapping(10)
        ->runInBackground();
}
