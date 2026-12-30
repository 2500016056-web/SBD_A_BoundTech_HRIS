<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('mongo:ping', function () {
    DB::connection('mongodb')->getClient()->selectDatabase('admin')->command(['ping' => 1]);
    $this->info('MongoDB tersambung: ' . DB::connection('mongodb')->getDatabaseName());
});