<?php

use Illuminate\Support\Facades\Route;

// Shared file: add routes only inside your marked block (docs/SPEC.md §3, §5).

// >>> core
Route::get('/state', [\EmpireMcp\Http\Controllers\AccountPrefsController::class, 'state'])->name('state');
Route::put('/prefs', [\EmpireMcp\Http\Controllers\AccountPrefsController::class, 'update'])->name('prefs');
Route::get('/audit', [\EmpireMcp\Http\Controllers\AccountAuditController::class, 'index'])->name('audit');
Route::get('/messages', [\EmpireMcp\Http\Controllers\AccountMessagesController::class, 'index'])->name('messages');
// <<< core

// >>> oauth
// Connections of the signed-in user and the consent screen API (docs/SPEC.md §5.3).
Route::get('/connections', [\EmpireMcp\Http\Controllers\AccountConnectionsController::class, 'index'])->name('oauth.connections.index');
Route::delete('/connections/{id}', [\EmpireMcp\Http\Controllers\AccountConnectionsController::class, 'destroy'])->whereNumber('id')->name('oauth.connections.destroy');
Route::get('/oauth/requests/{requestId}', [\EmpireMcp\Http\Controllers\OAuthRequestController::class, 'show'])->where('requestId', '[A-Za-z0-9]{40}')->name('oauth.requests.show');
Route::post('/oauth/requests/{requestId}/approve', [\EmpireMcp\Http\Controllers\OAuthRequestController::class, 'approve'])->where('requestId', '[A-Za-z0-9]{40}')->name('oauth.requests.approve');
Route::post('/oauth/requests/{requestId}/deny', [\EmpireMcp\Http\Controllers\OAuthRequestController::class, 'deny'])->where('requestId', '[A-Za-z0-9]{40}')->name('oauth.requests.deny');
// <<< oauth
