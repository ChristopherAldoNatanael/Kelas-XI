<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! auth()->check() || auth()->user()->role !== 'super_admin') {
            abort(403, 'Akses ditolak. Hanya super admin yang diizinkan.');
        }

        return $next($request);
    }
}
