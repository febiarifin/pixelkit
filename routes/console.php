<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

Artisan::command('starter:prepare', function (): int {
    if (! config('app.key')) {
        $this->call('key:generate');
    }

    if (config('database.default') === 'sqlite') {
        $database = config('database.connections.sqlite.database');
        if ($database !== ':memory:' && ! File::exists($database)) {
            File::put($database, '');
        }
    }

    return 0;
})->purpose('Siapkan kunci aplikasi dan file SQLite jika belum tersedia');
