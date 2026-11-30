<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
// serve para confirmar a password do user antes de aceder a certas rotas
class ConfirmablePasswordController extends Controller
{
//mostra a vista de confirmacao de password
    public function show(): View
    {
        return view('auth.confirm-password');
    }

   //  confirma a password
    public function store(Request $request): RedirectResponse
    {
        // // compara o hash da password do user com a password que ele inseriu no formulario
        if (! Auth::guard('web')->validate([
            'email' => $request->user()->email,
            'password' => $request->password,
        ])) {
            throw ValidationException::withMessages([
                'password' => __('auth.password'),
            ]);
        }
         // se a password estiver correta , guarda na sessao que o user confirmou a password
        $request->session()->put('auth.password_confirmed_at', time());
         // autoriza e encaminha o user para a rota que ele pretendia aceder
        return redirect()->intended(
            route($request->user()->homeRoute(), absolute: false)
        );
    }
}
