<?php

use App\Http\Controllers\GoogleCloudController;
use Illuminate\Support\Facades\Route;

Route::POST('google', [GoogleCloudController::class, 'handle']);
