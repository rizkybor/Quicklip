<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\ClipController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\MusicController;
use App\Http\Controllers\Internal\ImportWorkerController;
use App\Http\Controllers\Internal\WorkerController;
use App\Http\Controllers\PublicationController;
use App\Http\Controllers\UploadController;
use App\Http\Controllers\VideoController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Middleware\ResolveWorkspace;
use App\Http\Middleware\VerifyWorkerSecret;
use Illuminate\Support\Facades\Route;

Route::get('/plans', [WorkspaceController::class, 'plans']);

Route::middleware('throttle:10,1')->group(function () {
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);
});

Route::post('/billing/webhook/mock', [BillingController::class, 'webhook'])->middleware(VerifyWorkerSecret::class);

Route::middleware(['auth:sanctum', ResolveWorkspace::class, 'throttle:240,1'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::get('/workspace', [WorkspaceController::class, 'show']);
    Route::patch('/workspace', [WorkspaceController::class, 'update']);

    Route::post('/uploads', [UploadController::class, 'init']);
    Route::post('/uploads/{video}/chunks', [UploadController::class, 'chunk']);
    Route::post('/uploads/{video}/complete', [UploadController::class, 'complete']);
    Route::post('/imports', [ImportController::class, 'store'])->middleware('throttle:20,60');

    Route::get('/videos', [VideoController::class, 'index']);
    Route::get('/videos/{video}', [VideoController::class, 'show'])->name('videos.show');
    Route::patch('/videos/{video}', [VideoController::class, 'update']);
    Route::delete('/videos/{video}', [VideoController::class, 'destroy']);
    Route::post('/videos/{video}/process', [VideoController::class, 'process']);
    Route::get('/videos/{video}/clips', [ClipController::class, 'index']);
    Route::post('/videos/{video}/clips', [ClipController::class, 'store'])->name('clips.store');
    Route::get('/jobs/{job}', [VideoController::class, 'job']);

    Route::get('/clips/{clip}', [ClipController::class, 'show'])->name('clips.show');
    Route::patch('/clips/{clip}', [ClipController::class, 'update'])->name('clips.update');
    Route::delete('/clips/{clip}', [ClipController::class, 'destroy']);
    Route::get('/music', [MusicController::class, 'index']);
    Route::post('/music', [MusicController::class, 'store'])->middleware('throttle:30,60');
    Route::delete('/music/{music}', [MusicController::class, 'destroy']);
    Route::post('/clips/{clip}/render', [ClipController::class, 'render']);
    Route::post('/clips/{clip}/translate', [ClipController::class, 'translate'])->name('clips.translate')->middleware('throttle:30,60');
    Route::get('/clips/{clip}/download', [ClipController::class, 'download']);
    Route::get('/clips/{clip}/srt', [ClipController::class, 'srt']);
    Route::post('/clips/{clip}/publications', [PublicationController::class, 'store']);

    Route::get('/publications', [PublicationController::class, 'index']);
    Route::delete('/publications/{publication}', [PublicationController::class, 'destroy']);

    Route::get('/channels', [ChannelController::class, 'index']);
    Route::post('/channels', [ChannelController::class, 'store']);
    Route::delete('/channels/{channel}', [ChannelController::class, 'destroy']);

    Route::get('/billing/ledger', [BillingController::class, 'ledger']);
    Route::post('/billing/checkout', [BillingController::class, 'checkout']);
    Route::post('/billing/topup', [BillingController::class, 'topup']);
});

Route::prefix('internal')->middleware(VerifyWorkerSecret::class)->group(function () {
    Route::get('/jobs/{job}', [WorkerController::class, 'jobContext']);
    Route::post('/jobs/{job}/events', [WorkerController::class, 'jobEvent']);
    Route::get('/clips/{clip}', [WorkerController::class, 'clipContext']);
    Route::post('/clips/{clip}/events', [WorkerController::class, 'clipEvent']);
    Route::get('/imports/{video}', [ImportWorkerController::class, 'context']);
    Route::post('/imports/{video}/events', [ImportWorkerController::class, 'event']);
});
