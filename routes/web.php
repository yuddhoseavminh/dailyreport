<?php

use Illuminate\Support\Facades\Route;

// The React SPA handles every non-API path; the API lives under /api.
Route::view('/{any?}', 'app')->where('any', '^(?!api|sanctum|up|storage).*$')->name('spa');
