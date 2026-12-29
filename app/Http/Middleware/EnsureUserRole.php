<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserRole
{
    /**
     * Pastikan pengguna yang login memiliki salah satu role yang diizinkan.
     *
     * Contoh pemakaian: ->middleware('role:admin')
     *
     * @param  string  ...$roles
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $userRole = strtolower(trim((string) ($user->role ?? '')));
        $roleId = (int) ($user->role_id ?? 0);

        $matches = in_array($userRole, $roles, true)
            || ($roleId === 1 && in_array('admin', $roles, true))
            || ($roleId === 2 && in_array('customer', $roles, true));

        if (! $matches) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses ke fitur ini.',
            ], 403);
        }

        return $next($request);
    }
}
