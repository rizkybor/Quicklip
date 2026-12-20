<?php

use App\Http\Controllers\AiSettingsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\ClipController;
use App\Http\Controllers\DescriptionTemplateController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\Internal\ImportWorkerController;
use App\Http\Controllers\Internal\WorkerController;
use App\Http\Controllers\MusicController;
use App\Http\Controllers\ProfileController;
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
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::patch('/profile', [ProfileController::class, 'update'])->middleware('throttle:10,1');
    Route::put('/profile/password', [ProfileController::class, 'password'])->middleware('throttle:6,1');
    Route::delete('/profile/sessions', [ProfileController::class, 'destroyOtherSessions']);
    Route::delete('/profile/sessions/{session}', [ProfileController::class, 'destroySession']);

    Route::get('/workspace', [WorkspaceController::class, 'show']);
    Route::get('/workspace/ai', [AiSettingsController::class, 'show']);
    Route::put('/workspace/ai', [AiSettingsController::class, 'update'])->middleware('throttle:20,1');
    Route::delete('/workspace/ai', [AiSettingsController::class, 'destroy']);
    Route::post('/workspace/ai/test', [AiSettingsController::class, 'test'])->middleware('throttle:10,1');
    Route::patch('/workspace', [WorkspaceController::class, 'update']);

    Route::post('/uploads', [UploadController::class, 'init'])->middleware('throttle:30,60');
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
    Route::post('/videos/{video}/clips/merge', [ClipController::class, 'merge'])->name('clips.merge');
    Route::get('/jobs/{job}', [VideoController::class, 'job']);

    Route::get('/clips/{clip}', [ClipController::class, 'show'])->name('clips.show');
    Route::patch('/clips/{clip}', [ClipController::class, 'update'])->name('clips.update')->middleware('throttle:60,1');
    Route::delete('/clips/{clip}', [ClipController::class, 'destroy']);
    Route::get('/music', [MusicController::class, 'index']);
    Route::post('/music', [MusicController::class, 'store'])->middleware('throttle:30,60');
    Route::delete('/music/{music}', [MusicController::class, 'destroy']);
    Route::post('/clips/{clip}/render', [ClipController::class, 'render'])->middleware('throttle:30,1');
    Route::post('/videos/{video}/niche', [VideoController::class, 'niche'])->name('videos.niche')->middleware('throttle:20,60');
    Route::get('/description-templates', [DescriptionTemplateController::class, 'index']);
    Route::put('/description-templates', [DescriptionTemplateController::class, 'update']);
    Route::post('/clips/{clip}/dub', [ClipController::class, 'dubUpload'])->name('clips.dub')->middleware('throttle:30,60');
    Route::delete('/clips/{clip}/dub', [ClipController::class, 'dubDestroy'])->name('clips.dub.destroy');
    Route::post('/clips/{clip}/describe', [ClipController::class, 'describe'])->name('clips.describe')->middleware('throttle:30,60');
    Route::post('/clips/{clip}/translate', [ClipController::class, 'translate'])->name('clips.translate')->middleware('throttle:30,60');
    Route::post('/clips/{clip}/cover', [ClipController::class, 'cover'])->name('clips.cover')->middleware('throttle:60,10');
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
    Route::get('/videos/{video}/niche', [WorkerController::class, 'nicheContext']);
    Route::post('/videos/{video}/niche', [WorkerController::class, 'nicheEvent']);
    Route::get('/imports/{video}', [ImportWorkerController::class, 'context']);
    Route::post('/imports/{video}/events', [ImportWorkerController::class, 'event']);
});
