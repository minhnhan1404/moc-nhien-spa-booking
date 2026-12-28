<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOwnerRole
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect('/login');
        }

        if ($user->role !== UserRole::Owner) {
            abort(403, 'Chỉ chủ cửa hàng (owner) mới có quyền thực hiện thao tác này.');
        }

        return $next($request);
    }
}
