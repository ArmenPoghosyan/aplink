<?php

use App\Http\Controllers\{ActivityController, AppTokenController, AutomationController, BoardController, DeviceController, HomeController, InitController, RoomController, TileGroupController};
use Illuminate\Support\Facades\{Broadcast, Route};
use Laravel\Passport\Http\Middleware\CheckToken;

//* The phone app (resources/app): the same requests as the web pages make, with the token
//* it was given when the user approved it on the website, for the "app" scope. Named api.*
//* Its pushes over Reverb, as the web pages get them: /api/broadcasting/auth
Broadcast::routes(['middleware' => ['auth:api', CheckToken::using('app')]]);

Route::middleware(['auth:api', CheckToken::using('app'), 'verified'])->name('api.')->group(function () {
	Route::get('/init', InitController::class)->name('init');
	Route::delete('/token', [AppTokenController::class, 'destroy'])->name('token.destroy');

	Route::patch('/homes/{home}', [HomeController::class, 'update'])->name('homes.update');
	Route::patch('/homes/{home}/layout', [HomeController::class, 'layout'])->name('homes.layout');
	Route::resource('homes.rooms', RoomController::class)->only(['store', 'update', 'destroy'])->scoped();
	Route::resource('homes.groups', TileGroupController::class)->only(['store', 'update', 'destroy'])->scoped();
	Route::get('/homes/{home}/activity', [ActivityController::class, 'changes'])->name('homes.activity');

	//* Before /devices/{device:uuid}, which would take "state" for a uuid
	Route::patch('/devices/state', [DeviceController::class, 'states'])->name('devices.states');
	Route::patch('/devices/{device:uuid}', [DeviceController::class, 'update'])->name('devices.update');
	Route::patch('/devices/{device:uuid}/state', [DeviceController::class, 'state'])->name('devices.state');
	Route::get('/devices/{device:uuid}/history', [DeviceController::class, 'history'])->name('devices.history');
	Route::get('/devices/{device:uuid}/readings', [DeviceController::class, 'readings'])->name('devices.readings');

	//* No builder in the app: automations and scenes are switched on and off, set and stopped
	Route::patch('/automations/{automation:uuid}', [AutomationController::class, 'update'])->name('automations.update');
	Route::get('/automations/{automation:uuid}/runs', [AutomationController::class, 'runs'])->name('automations.runs');
	Route::post('/automations/{automation:uuid}/run', [AutomationController::class, 'run'])->name('automations.run');
	Route::post('/automations/{automation:uuid}/stop', [AutomationController::class, 'stop'])->name('automations.stop');

	Route::post('/boards/{board:uuid}/ping', [BoardController::class, 'ping'])->name('boards.ping');
	Route::post('/boards/{board:uuid}/status', [BoardController::class, 'status'])->name('boards.status');
	Route::post('/boards/{board:uuid}/restart', [BoardController::class, 'restart'])->name('boards.restart');
});
