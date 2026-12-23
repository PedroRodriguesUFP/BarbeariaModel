<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class NewPasswordController extends Controller
{
    // mostra a vista de reset de password
    public function create(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token, // token identifica e valida o pedido de reset de password
            'email' => $request->query('email'), // identifica a conta do user que pediu o reset de password
        ]);
    }

    /**
     * Handle an incoming new password request.
     *
     * @throws ValidationException
     */
    // valida o pedido de reset de password e altera a password do user
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);
        // reset verifica se  o pedido de reset de password é válido
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),// so aceita os campos email, password, password_confirmation e token
            function (User $user) use ($request): void {
                // forcefill ignora o fillable do model e força a alteração da password do user
                $user->forceFill([
                    'password' => Hash::make($request->password), // gera um hash da nova password do user
                    'remember_token' => Str::random(60), // gera um token de sessão
                ])->save(); //
                // apaga todas as sessões do user para que ele tenha de fazer login com a nova password
                DB::table('sessions')
                    ->where('user_id', $user->id) // todas as sessoes de um user especifico
                    ->delete();

                event(new PasswordReset($user));
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()
                ->route('login')
                ->with('success', __('Password alterada. Já podes entrar.'))
            : back()->withErrors([
                'email' => __('Link de recuperação inválido ou expirado.'),
            ]);
    }
}
