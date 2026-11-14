<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequireAdmin
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->is_admin, 403, '管理者権限が必要です。');
        return $next($request)->header('Cache-Control', 'no-store');
    }
}
