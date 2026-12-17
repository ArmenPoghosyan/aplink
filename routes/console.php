<?php

use App\Models\{AutomationLog, Board, DeviceStateChange};
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\{Artisan, Schedule};

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

//* A board that hasn't been heard from for a while is offline: one that sleeps between
//* reports never says when it stops, as it holds no MQTT connection to leave a last will
Schedule::call(function () {
	Board::where('is_online', true)
		->where('last_active', '<', now()->subMinutes(Board::INACTIVE_AFTER_MINUTES))
		->get()
		->each(fn(Board $board) => $board->set_online(false));
})->name('boards:inactive')->everyMinute();

//* Telescope records everything, so only the last two days are kept
Schedule::command('telescope:prune --hours=48')->daily();

//* The devices' history goes back DeviceStateChange::KEPT_DAYS, the automations' AutomationLog::KEPT_DAYS
Schedule::command('model:prune', ['--model' => [DeviceStateChange::class, AutomationLog::class]])->daily();
