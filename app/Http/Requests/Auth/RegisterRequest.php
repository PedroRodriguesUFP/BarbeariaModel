<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Validação do registo público.
 *
 * Repara no que NÃO está aqui: o papel (role). Quem se regista é sempre
 * cliente, e isso é decidido no servidor, nunca por um campo do formulário.
 */
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Só visitantes chegam aqui: a rota está protegida pelo middleware "guest".
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'phone' => ['nullable', 'numeric', 'digits_between:8,20'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => __('Indique o seu nome.'),
            'email.required' => __('Indique o seu email.'),
            'email.email' => __('Indique um email válido.'),
            'email.unique' => __('Já existe uma conta com este email.'),
            'phone.numeric' => __('Indique um número de telemóvel válido.'),
            'phone.digits_between' => __('O número de telemóvel deve ter entre 8 e 20 dígitos.'),
            'password.required' => __('Escolha uma palavra-passe.'),
            'password.confirmed' => __('A confirmação da palavra-passe não coincide.'),
        ];
    }
}
