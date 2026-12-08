<?php

# [BACKEND] Definisi perintah CLI Artisan kustom dan jadwal tugas (scheduler) aplikasi

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

# Perintah Artisan bawaan `php artisan inspire` untuk menampilkan kutipan inspiratif di terminal
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
