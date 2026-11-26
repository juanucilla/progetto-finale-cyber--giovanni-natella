<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class RateLimit
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = 'global-rate-limit:' . ($request->user()?->id ?: $request->ip());

        if (RateLimiter::tooManyAttempts($key, 60)) {
            return response('Too many requests. Please try again later.', 429);
        }

        RateLimiter::hit($key, 60);

        return $next($request);
    }
}
