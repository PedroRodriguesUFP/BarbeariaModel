<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Define o idioma do pedido a partir do que está guardado na sessão
 * (ver rota de troca de idioma), com fallback para o idioma por omissão.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $defaultLocale = config('app.locale', 'en');
        $locale = $request->session()->get('locale', $defaultLocale);

        if (! in_array($locale, ['pt', 'en'], true)) {
            $locale = $defaultLocale;
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
