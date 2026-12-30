<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect('/login');
        }

        if ($user->email_verified_at === null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Vui lòng xác thực email trước khi tiếp tục.'], 403);
            }

            return redirect('/verify-email');
        }

        return $next($request);
    }
}
