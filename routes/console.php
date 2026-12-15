<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pembersihan rutin token reset password, job gagal lama, dan arsip .txt WA melewati masa retensi
Schedule::command('auth:clear-resets')->dailyAt('02:15');
Schedule::command('queue:prune-failed --hours=168')->dailyAt('02:30');
Schedule::command('wa:prune-exports --days=90')->dailyAt('03:00')->withoutOverlapping();

// Auto-save kontak WA Business yang belum disave ke Google Contacts sesuai interval masing-masing CS
Schedule::command('wa:sync-google-contacts')->everyFiveMinutes()->withoutOverlapping();
