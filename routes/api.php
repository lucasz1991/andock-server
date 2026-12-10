<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AgentController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CommandController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\PairingController;
use App\Http\Controllers\Api\V1\RecordingController;
use App\Http\Controllers\Api\V1\SiteController;
use App\Http\Controllers\Api\V1\StatusController;
use App\Http\Controllers\Api\V1\UploadController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::middleware('user.token')->group(function () {
            Route::get('me', [AuthController::class, 'me']);
            Route::post('logout', [AuthController::class, 'logout']);
        });
    });
    // A phone hands in its one-time code here; the code is its only credential.
    Route::post('pair', [PairingController::class, 'pair'])->middleware('throttle:10,1');
    // Or it signs in with the owner's e-mail address and password; the limit is defined in AppServiceProvider.
    Route::post('pair/login', [PairingController::class, 'login'])->middleware('throttle:pair-login');
    Route::middleware('user.token')->group(function () {
        Route::post('pairing-codes', [PairingController::class, 'store'])->middleware('throttle:20,1');
        Route::delete('agents/{agent}', [AgentController::class, 'destroy']);
        Route::post('agents/enroll', [AgentController::class, 'enroll']);
        Route::get('status', StatusController::class);
        Route::get('devices/{device}', [DeviceController::class, 'show']);
        Route::get('devices/{device}/preview', [DeviceController::class, 'preview']);
        Route::post('commands', [CommandController::class, 'store']);
        Route::get('commands/{command}', [CommandController::class, 'show']);
        Route::get('live/ice', [CommandController::class, 'ice'])->middleware('throttle:30,1');
        Route::patch('sites/{site}', [SiteController::class, 'update']);
        Route::patch('agents/{agent}', [AgentController::class, 'update']);
        Route::get('recordings', [RecordingController::class, 'index']);
        Route::get('recordings/{recording}/download', [RecordingController::class, 'download']);
        Route::post('recordings/{recording}/request', [RecordingController::class, 'requestUpload']);
        Route::delete('recordings/{recording}', [RecordingController::class, 'destroy']);
        Route::get('events', [EventController::class, 'index']);
        Route::post('events/{event}/acknowledge', [EventController::class, 'acknowledge']);
        Route::patch('account', [AccountController::class, 'update']);
    });
    Route::middleware('agent.token')->group(function () {
        Route::post('agents/{agent}/heartbeat', [AgentController::class, 'heartbeat']);
        // About one picture per watched phone and heartbeat; the per-computer limit is defined in AppServiceProvider.
        Route::post('agents/{agent}/previews', [AgentController::class, 'preview'])->middleware('throttle:agent-previews');
        Route::get('agents/{agent}/commands/next', [AgentController::class, 'nextCommand']);
        Route::post('commands/{command}/result', [CommandController::class, 'result']);
        Route::post('events', [EventController::class, 'store']);
        Route::post('recordings', [RecordingController::class, 'store']);
        Route::post('recordings/index', [RecordingController::class, 'reportIndex']);
        Route::post('recordings/uploads', [UploadController::class, 'start']);
        Route::put('recordings/uploads/{recording}', [UploadController::class, 'append']);
        Route::post('recordings/uploads/{recording}/complete', [UploadController::class, 'complete']);
    });
});
