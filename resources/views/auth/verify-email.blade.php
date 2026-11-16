@extends('layouts.barbearia')

@section('title', 'Verificar email')

@section('content')
<div class="wrap">
    <header class="page-head">
        <div>
            <h1>Verificar endereço de email</h1>
            <p class="sub">Confirma o teu email para ativares a tua conta na Barbearia.</p>
        </div>
    </header>

    <div class="page-body narrow">
        @if (session('status') === 'verification-link-sent')
            <p class="flash" role="status">Enviámos um novo código de verificação para o teu email.</p>
        @elseif (session('status') === 'email-verified')
            <p class="flash" role="status">Email verificado com sucesso.</p>
        @endif

        @if ($errors->has('code'))
            <p class="flash" style="background: #fef2f2; color: #991b1b; border-color: #fecaca;" role="alert">
                {{ $errors->first('code') }}
            </p>
        @endif

        <div class="form-card">
            <p style="margin-bottom: 1.25rem;">
                Enviámos um <strong>código de 6 dígitos</strong> para
                <strong>{{ auth()->user()->email }}</strong>.
                Verifica a tua caixa de entrada (ou pasta de Spam) e introduz o código abaixo:
            </p>

            <form method="POST" action="{{ route('verification.code') }}">
                @csrf

                <div class="field" style="margin-bottom: 1.25rem;">
                    <label for="code" style="font-weight: 600; display: block; margin-bottom: 0.5rem;">
                        Código de Verificação (6 dígitos)
                    </label>
                    <input
                        id="code"
                        name="code"
                        type="text"
                        inputmode="numeric"
                        pattern="[0-9]*"
                        maxlength="6"
                        placeholder="Ex: 482910"
                        value="{{ old('code') }}"
                        required
                        autofocus
                        style="font-size: 1.5rem; letter-spacing: 0.25rem; text-align: center; font-weight: 700;"
                    >
                </div>

                <div class="form-actions" style="display: flex; gap: 0.75rem; align-items: center;">
                    <button class="btn" type="submit" style="flex: 1;">
                        Confirmar Código
                    </button>
                </div>
            </form>

            <hr style="margin: 1.5rem 0; border: 0; border-top: 1px solid #e5e7eb;">

            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <button class="btn ghost" type="submit" style="font-size: 0.9rem;">
                        Reenviar código por email
                    </button>
                </form>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="btn ghost" type="submit" style="font-size: 0.9rem; color: #6b7280;">
                        Terminar sessão
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
