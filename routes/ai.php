<?php

use App\Mcp\Servers\AplinkServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Middleware\CheckToken;

//* Assistants like Claude find the OAuth server here and register themselves
//* as clients. Anyone may register, so not too often.
Route::middleware('throttle:30,1')->group(fn() => Mcp::oauthRoutes());

//* Only with a token the user granted for MCP, not one of Google Home's
Mcp::web('/mcp', AplinkServer::class)->middleware(['auth:api', CheckToken::using('mcp:use')]);
