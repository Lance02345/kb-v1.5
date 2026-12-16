<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class IsSuperAdminMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless((bool) $request->user()?->is_superadmin, 403, 'Only a superadmin can do this.');

        return $next($request);
    }
}
