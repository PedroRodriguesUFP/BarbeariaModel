<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;

class GoogleLoginController extends Controller
{
    public function redirect()
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback()
    {
        // Sem stateless(): mantém a proteção "state" contra CSRF no fluxo OAuth.
        $googleUser = Socialite::driver('google')->user();

        // Procura primeiro pelo Google ID.
        $user = User::where(
            'google_id',
            $googleUser->getId()
        )->first();

        // Já existe uma conta com este email, mas ainda não ligada ao Google?
        // Não ligamos automaticamente: quem se registou primeiro com o email
        // de outra pessoa não pode ficar com a conta assim que a vítima tentar
        // entrar com Google. A ligação só se confirma a pedir login normal.
        if (! $user && User::where('email', $googleUser->getEmail())->exists()) {
            return redirect()
                ->route('login')
                ->withErrors([
                    'email' => __('Já existe uma conta com este email. Inicie sessão com a password para a associar ao Google.'),
                ]);
        }

        // Se não existir conta, cria um cliente novo.
        if (! $user) {
            $user = User::create([
                'name' => $googleUser->getName(),
                'email' => $googleUser->getEmail(),
                'google_id' => $googleUser->getId(),
                'password' => null,
                'active' => true,
            ]);
            // 'role' não está no $fillable: atribui-se à parte.
            $user->changeRole(UserRole::Client);
        }

        // Não deixa contas desativadas entrar.
        if (! $user->active) {
            return redirect()
                ->route('login')
                ->withErrors([
                    'email' => __('Esta conta encontra-se desativada.'),
                ]);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        Auth::login($user);

        request()->session()->regenerate();

        return redirect()->intended(
            route($user->homeRoute())
        );
    }
}
