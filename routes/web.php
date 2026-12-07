<?php

use Illuminate\Support\Facades\Route;

// The demo browser UI lives in public/app.html; send visitors there.
Route::get('/', fn () => redirect('/app.html'));
