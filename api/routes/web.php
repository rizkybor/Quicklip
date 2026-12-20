<?php

use App\Http\Controllers\MediaController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json(['app' => 'Quicklip API', 'ok' => true]));

Route::get('/media', [MediaController::class, 'show'])->name('media.show')->middleware('signed');
