@extends('layouts.barbearia')

@section('title', 'Nova marcação')

@section('content')
<div class="wrap">
    <header class="page-head">
        <div>
            <h1>Nova marcação</h1>
            <p class="sub">Escolha o serviço, o barbeiro e um horário livre.</p>
        </div>
    </header>

    <div class="page-body narrow">
        @include('partials.messages')

        <div class="form-card">
            <form action="{{ route('appointments.store') }}" method="POST" data-submit-feedback>
                @csrf

                @include('appointments._fields')

                <div class="form-actions">
                    <button class="btn btn-inline-icon" type="submit" data-loading-text="A confirmar marcação…">
                        <i data-lucide="check" class="icon" aria-hidden="true"></i>
                        Criar marcação
                    </button>
                    <a class="btn ghost" href="{{ route('appointments.index') }}">Voltar</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
