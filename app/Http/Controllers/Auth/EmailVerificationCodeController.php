<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Gestão da validação do código OTP de 6 dígitos para verificação de email.
 */
class EmailVerificationCodeController extends Controller
{
    /**
     * Valida o código introduzido no formulário de verificação.
     */
    public function verify(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'size:6'], // codigo e obrigatorio, deve ser string e ter exatamente 6 digitos
        ], [
            'code.required' => 'Por favor, introduz o código de 6 dígitos que recebeste no teu email.',
            'code.size' => 'O código de verificação deve ter exatamente 6 dígitos.',
        ]);

        $user = $request->user();
        // se o user tiver verificado o email redireciona o para a rota home
        if ($user->hasVerifiedEmail()) {
            return redirect()->intended(route($user->homeRoute()));
        }
            
        if (! $user->verifyEmailCode($request->string('code')->toString())) {
            return back()->withErrors([
                'code' => 'O código introduzido é inválido ou já expirou. Clica em "Reenviar código" para receber um novo.',
            ]);
        }

        return redirect()
            ->route('appointments.index')
            ->with('success', 'Email verificado com sucesso! A tua conta está ativa.');
    }
}
