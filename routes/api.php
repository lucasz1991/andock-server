<?php

use App\Http\Controllers\Api\V1\AgentController;
use App\Http\Controllers\Api\V1\CommandController;
use App\Http\Controllers\Api\V1\RecordingController;
use App\Http\Controllers\Api\V1\StatusController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('agents/enroll', [AgentController::class, 'enroll']);
    Route::middleware('agent.token')->group(function () {
        Route::post('agents/{agent}/heartbeat', [AgentController::class, 'heartbeat']);
        Route::get('agents/{agent}/commands/next', [AgentController::class, 'nextCommand']);
        Route::post('commands/{command}/result', [CommandController::class, 'result']);
        Route::post('recordings', [RecordingController::class, 'store']);
    });
    Route::middleware('admin.token')->group(function () {
        Route::get('status', StatusController::class);
        Route::post('commands', [CommandController::class, 'store']);
        Route::get('recordings', [RecordingController::class, 'index']);
        Route::get('recordings/{recording}/download', [RecordingController::class, 'download']);
    });
});
