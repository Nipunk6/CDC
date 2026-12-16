<?php

use Illuminate\Support\Facades\Route;

// The backend is an API only; the root answers a short health message.
Route::get('/', fn () => response()->json(['name' => 'CDC API', 'status' => 'ok']));
