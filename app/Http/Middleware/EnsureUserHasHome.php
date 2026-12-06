<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every device lives in a home, so the user creates one before anything else
 */
class EnsureUserHasHome
{
	/**
	 * Handle an incoming request.
	 *
	 * @param  Closure(Request): (Response)  $next
	 */
	public function handle(Request $request, Closure $next): Response
	{
		if (!$request->user()?->homes()->exists()) {
			return redirect()->route('homes.create');
		}

		return $next($request);
	}
}
