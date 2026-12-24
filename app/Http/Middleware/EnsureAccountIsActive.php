<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Antes, só o login e a API verificavam "active": uma conta desativada a
 * meio de uma sessão já iniciada continuava a ter acesso ao site enquanto
 * a sessão durasse. Este middleware corta o acesso assim que a conta for
 * desativada, no pedido seguinte do próprio utilizador.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->active) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->withErrors(['email' => __('Esta conta encontra-se desativada.')]);
        }

        return $next($request);
    }
}
