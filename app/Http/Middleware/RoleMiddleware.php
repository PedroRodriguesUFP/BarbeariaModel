<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Só deixa passar quem tiver um dos papéis indicados na rota
 * (ex.: ->middleware('role:admin')). Sem sessão, manda para o login.
 */
class RoleMiddleware
{
    public function handle(
        Request $request,
        Closure $next,
        string ...$roles
    ): Response {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        if (! in_array($user->role->value, $roles)) {
            abort(403, 'Não tens permissão para aceder a esta página.');
        }

        return $next($request);
    }
}