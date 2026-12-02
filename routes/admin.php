<?php

use Illuminate\Support\Facades\Route;

// Shared file: add routes only inside your marked block (docs/SPEC.md §3, §5).

// >>> core
Route::get('/config', [\EmpireMcp\Http\Controllers\AdminConfigController::class, 'show'])->name('config.show');
Route::put('/config', [\EmpireMcp\Http\Controllers\AdminConfigController::class, 'update'])->name('config.update');
Route::get('/overview', [\EmpireMcp\Http\Controllers\AdminOverviewController::class, 'show'])->name('overview');
// <<< core

// >>> oauth
// All users' OAuth connections (docs/SPEC.md §5.4).
Route::get('/connections', [\EmpireMcp\Http\Controllers\AdminConnectionsController::class, 'index'])->name('oauth.connections.index');
Route::delete('/connections/{id}', [\EmpireMcp\Http\Controllers\AdminConnectionsController::class, 'destroy'])->whereNumber('id')->name('oauth.connections.destroy');
// <<< oauth
