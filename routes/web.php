<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AutomationController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\ConnectedApplicationController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InitController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\TileGroupController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
	return Inertia::render('Welcome', [
		'canLogin' => Route::has('login'),
		'canRegister' => Route::has('register'),
		'laravelVersion' => Application::VERSION,
		'phpVersion' => PHP_VERSION,
	]);
});

Route::middleware(['auth', 'verified'])->group(function () {
	Route::resource('homes', HomeController::class)->only(['create', 'store']);

	//* Nothing else works until the user has a home
	Route::middleware('has_home')->group(function () {
		Route::get('/dashboard', [HomeController::class, 'index'])->name('dashboard');

		Route::resource('homes', HomeController::class)->only(['show', 'edit', 'update']);
		Route::resource('homes.rooms', RoomController::class)->only(['store', 'update', 'destroy'])->scoped();
		Route::resource('homes.groups', TileGroupController::class)->only(['store', 'update', 'destroy'])->scoped();
		Route::patch('/homes/{home}/layout', [HomeController::class, 'layout'])->name('homes.layout');

		//* Before /devices/{device:uuid}, which would take "state" for a uuid
		Route::patch('/devices/state', [DeviceController::class, 'states'])->name('devices.states');
		Route::patch('/devices/{device:uuid}', [DeviceController::class, 'update'])->name('devices.update');
		Route::patch('/devices/{device:uuid}/state', [DeviceController::class, 'state'])->name('devices.state');
		Route::get('/devices/{device:uuid}/history', [DeviceController::class, 'history'])->name('devices.history');
		Route::get('/devices/{device:uuid}/readings', [DeviceController::class, 'readings'])->name('devices.readings');

		Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');
		Route::get('/homes/{home}/activity', [ActivityController::class, 'changes'])->name('homes.activity');

		Route::get('/automations', [AutomationController::class, 'index'])->name('automations.index');
		Route::get('/automations/{automation:uuid}', [AutomationController::class, 'edit'])->name('automations.edit');
		Route::post('/homes/{home}/automations', [AutomationController::class, 'store'])->name('homes.automations.store');
		Route::patch('/automations/{automation:uuid}', [AutomationController::class, 'update'])->name('automations.update');
		Route::delete('/automations/{automation:uuid}', [AutomationController::class, 'destroy'])->name('automations.destroy');
		Route::get('/automations/{automation:uuid}/runs', [AutomationController::class, 'runs'])->name('automations.runs');
		Route::post('/automations/{automation:uuid}/run', [AutomationController::class, 'run'])->name('automations.run');
		Route::post('/automations/{automation:uuid}/stop', [AutomationController::class, 'stop'])->name('automations.stop');

		Route::get('/boards', [BoardController::class, 'index'])->name('boards.index');
		Route::post('/boards/{board:uuid}/ping', [BoardController::class, 'ping'])->name('boards.ping');
		Route::post('/boards/{board:uuid}/status', [BoardController::class, 'status'])->name('boards.status');
		Route::post('/boards/{board:uuid}/restart', [BoardController::class, 'restart'])->name('boards.restart');
	});
});

Route::middleware('auth')->group(function () {
	//* Everything the pages show, for the web interface's stores
	Route::get('/init', InitController::class)->name('init');

	Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
	Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

	Route::delete('/profile/connected-applications/{tokenId}', [ConnectedApplicationController::class, 'destroy'])
		->name('connected-applications.destroy');
});

require __DIR__ . '/auth.php';
