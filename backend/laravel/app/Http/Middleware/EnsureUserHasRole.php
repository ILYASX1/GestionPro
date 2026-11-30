<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restreint une route à un ou plusieurs rôles.
 * Le rôle est toujours lu depuis l'utilisateur authentifié (jamais depuis
 * un header ou une donnée envoyée par le frontend).
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401, 'Non authentifié.');
        }

        if (! in_array($user->role, $roles, true)) {
            abort(403, "Accès refusé. Rôle requis : ".implode(', ', $roles).'.');
        }

        return $next($request);
    }
}
