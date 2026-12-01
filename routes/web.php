<?php

use Illuminate\Support\Facades\Route;

// Semua URL web (kecuali /api) diarahkan ke Vue SPA di app.blade.php
Route::view('/{any?}', 'app')->where('any', '^(?!api).*$');
