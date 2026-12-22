<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminRole
{
    /**
     * Pastikan akun yang terautentikasi memiliki hak akses Admin.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$user->isAdmin()) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: fitur ini khusus untuk hak akses Admin.',
                ], 403);
            }

            abort(403, 'Anda tidak memiliki hak akses Admin.');
        }

        return $next($request);
    }
}
