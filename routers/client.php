<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Http\Controllers\ClientSrvController;

Route::get('/servers', [ClientSrvController::class, 'index']);
Route::get('/servers/{server}', [ClientSrvController::class, 'show']);
Route::put('/servers/{server}', [ClientSrvController::class, 'update']);
Route::post('/servers/{server}', [ClientSrvController::class, 'update']);
Route::post('/servers/{server}/reset', [ClientSrvController::class, 'reset']);
