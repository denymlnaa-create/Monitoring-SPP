<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEditorRole
{
    /**
     * Pastikan akun yang terautentikasi memiliki hak akses Admin atau Editor.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$user->canEdit()) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: akun Anda berstatus Read Only.',
                ], 403);
            }

            abort(403, 'Anda tidak memiliki hak akses untuk mengubah data.');
        }

        return $next($request);
    }
}
