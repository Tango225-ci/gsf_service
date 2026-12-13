<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un compte suspendu ou supprimé ne peut plus utiliser l'API, même avec un jeton encore valable.
 * Réponse 401 : l'app ferme alors la session.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->isActive()) {
            $user->tokens()->delete();
            abort(401, 'Ce compte est suspendu. Contactez GSF Service.');
        }

        return $next($request);
    }
}
