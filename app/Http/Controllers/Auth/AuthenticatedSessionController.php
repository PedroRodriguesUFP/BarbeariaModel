<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{


    // devolve a vista de autenticacao 
    public function create(): View
    {
        return view('auth.login');
    }
 // valida a autenticacao do utilizador e redireciona para a rota home

    public function store(LoginRequest $request): RedirectResponse
    {    // carrega o metodo do LoginRequest que valida o email e a password do utilizador
        $request->authenticate();
         // regenera o id da sessão para evitar ataques de quem saiba o id
        $request->session()->regenerate();
        // redireciona para a rota que o utilizador pretendia , caso nao exista , redireciona para a homeroute dependente do seu role
        return redirect()->intended(
            route($request->user()->homeRoute(), absolute: false)
        ); 
    }

    
// termina a sessao do user 
    public function destroy(Request $request): RedirectResponse
    {
        //  seleciona o sistema de autenticacao web e termina a sessao desse sistema
        Auth::guard('web')->logout();
        // invalida a sessao 
        $request->session()->invalidate();
        // regenera o token crsf
        $request->session()->regenerateToken();
          // redireciona a rota para home
        return redirect()->route('home');
    }
}
