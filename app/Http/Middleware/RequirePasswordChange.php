<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequirePasswordChange
{
    public function handle(Request $r, Closure $next)
    {
        if ($r->user()?->must_change_password && ! $r->routeIs('password.*', 'logout')) {
            return redirect()->route('password.edit');
        }

        return $next($r);
    }
}
