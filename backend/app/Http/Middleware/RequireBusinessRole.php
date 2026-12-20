<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequireBusinessRole
{
    public function handle(Request $request, Closure $next, string $role)
    {
        $actor = $request->user();
        abort_unless($actor?->TenVaiTro === $role && $actor->MaNV, 403,
            'Vai trò hiện tại không được thực hiện bước này.');
        if ($role === 'Ban giam doc') {
            $request->merge(['MaNVDuyet' => $actor->MaNV]);
        } elseif ($role === 'Mua hang') {
            $request->merge(['MaNV' => $actor->MaNV]);
        }
        return $next($request);
    }
}
