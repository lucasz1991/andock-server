<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AgentController;
use App\Http\Controllers\Api\V1\CommandController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\PairingController;
use App\Http\Controllers\Api\V1\RecordingController;
use App\Http\Controllers\Api\V1\SiteController;
use App\Http\Controllers\Api\V1\StatusController;
use App\Http\Controllers\DashboardController;
use App\Support\DesktopApp;
use Illuminate\Support\Facades\Route;

Route::get('/login', fn () => view('login'))->name('login');
Route::post('/login', [DashboardController::class, 'login'])->middleware('throttle:10,1')->name('login.submit');
Route::get('/register', fn () => view('register'))->name('register');
Route::post('/register', [DashboardController::class, 'register'])->middleware('throttle:10,1')->name('register.submit');
Route::post('/logout', [DashboardController::class, 'logout'])->name('logout');
Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard.view');
Route::get('/recordings/{recording}/download', [DashboardController::class, 'download'])->name('recordings.download');
// The short address a QR code on the page "Geräte" names, so the owner gets to the download on the phone.
Route::get('/app', [DashboardController::class, 'app'])->name('app');
Route::get('/app/andock-mobil.apk', [DashboardController::class, 'appDownload'])->name('app.download');
// No file name in the address: a web server in front may answer addresses ending in .exe itself, as static files.
Route::get('/app/andock/{platform}', [DashboardController::class, 'desktopDownload'])->whereIn('platform', array_keys(DesktopApp::PLATFORMS))->name('app.desktop');
Route::get('/devices/{device}', [DashboardController::class, 'device'])->whereNumber('device')->name('device');
Route::get('/{page}', [DashboardController::class, 'index'])->whereIn('page', ['devices', 'monitoring', 'recordings', 'events', 'activity', 'settings'])->name('page');

// The browser dashboard uses its login session (with CSRF protection) for the
// same controllers that clients reach with a bearer token under /api/v1.
Route::prefix('web-api')->middleware('user.session')->group(function () {
    Route::get('status', StatusController::class);
    Route::get('devices/{device}', [DeviceController::class, 'show']);
    Route::get('devices/{device}/preview', [DeviceController::class, 'preview']);
    Route::get('recordings', [RecordingController::class, 'index']);
    Route::post('recordings/{recording}/request', [RecordingController::class, 'requestUpload']);
    Route::delete('recordings/{recording}', [RecordingController::class, 'destroy']);
    Route::post('commands', [CommandController::class, 'store']);
    Route::get('commands/{command}', [CommandController::class, 'show']);
    Route::get('live/ice', [CommandController::class, 'ice'])->middleware('throttle:30,1');
    Route::get('events', [EventController::class, 'index']);
    Route::post('events/{event}/acknowledge', [EventController::class, 'acknowledge']);
    Route::patch('account', [AccountController::class, 'update']);
    Route::patch('sites/{site}', [SiteController::class, 'update']);
    Route::patch('agents/{agent}', [AgentController::class, 'update']);
    Route::delete('agents/{agent}', [AgentController::class, 'destroy']);
    Route::post('pairing-codes', [PairingController::class, 'store'])->middleware('throttle:20,1');
});
