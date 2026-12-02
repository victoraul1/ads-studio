<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class LocalPreviewLogin
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('local')
            && config('ads.local_auto_login_enabled', false)
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true)
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && Auth::guest()) {
            $previewUser = User::where('email', 'preview@example.test')->first();

            if ($previewUser !== null) {
                Auth::login($previewUser);
                $request->session()->regenerate();
            }
        }

        return $next($request);
    }
}
