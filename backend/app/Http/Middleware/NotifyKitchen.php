<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;

class NotifyKitchen
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if (config('restaurant.live') && !$request->isMethodSafe() && $response->isSuccessful()
            && $request->is('api/orders/*','api/bep-bar/*')) {
            try {
                Http::timeout(0.4)->withoutRedirecting()->post('http://127.0.0.1:8787/changed');
            } catch (ConnectionException $e) {
                // Clients fall back to polling when the relay is unavailable.
            }
        }
        return $response;
    }
}
