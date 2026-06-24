<?php

use Illuminate\Support\Facades\Route;
use Nimbbl\Laravel\Http\Controllers\CallbackController;
use Nimbbl\Laravel\Http\Controllers\WebhookController;

Route::group([
    'prefix' => config('nimbbl.webhook_path'),
    'middleware' => config('nimbbl.route_middleware', ['api']),
], function () {
    Route::post('/', WebhookController::class)->name('nimbbl.webhook');
});

Route::group([
    'prefix' => config('nimbbl.callback_path'),
    'middleware' => config('nimbbl.route_middleware', ['api']),
], function () {
    Route::match(['get', 'post'], '/', CallbackController::class)->name('nimbbl.callback');
});
