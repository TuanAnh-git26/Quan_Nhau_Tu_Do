<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class NotifyChanges
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if (!config('restaurant.live') || !$request->is('api/*') || !$response->isSuccessful()
            || !in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $response;
        }

        // Only fixed resource names leave Laravel. Never send request or response data.
        $topic = match ($request->segment(2)) {
            'menu-items', 'categories' => 'catalog',
            'areas', 'tables', 'reservations', 'customers' => 'dining',
            'orders' => 'orders',
            'bep-bar', 'service-notifications' => 'kitchen',
            'complaints' => 'complaints',
            'inventory', 'ingredients', 'suppliers' => 'inventory',
            'cashier' => 'cashier',
            'hr', 'employees' => 'hr',
            'finance' => 'finance',
            'system' => $request->segment(3) === 'tickets' ? 'support' : 'access',
            'auth' => $request->segment(3) === 'change-password' ? 'access' : null,
            default => null,
        };
        if ($topic !== null) {
            try {
                Http::withHeaders(['X-QNTD-Topic' => $topic])
                    ->connectTimeout(0.2)->timeout(0.4)->withoutRedirecting()
                    ->post('http://127.0.0.1:8787/changed');
            } catch (ConnectionException $e) {
                // The write has succeeded. A disconnected client will poll and resync.
            }
        }
        return $response;
    }
}
