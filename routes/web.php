<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/login', fn () => view('login'))->name('login');
Route::post('/login', [DashboardController::class, 'login'])->name('login.submit');
Route::post('/logout', [DashboardController::class, 'logout'])->name('logout');
Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/recordings/{recording}/download', [DashboardController::class, 'download'])->name('recordings.download');
