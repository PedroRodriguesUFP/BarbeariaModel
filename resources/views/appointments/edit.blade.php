@extends('layouts.barbearia')

@section('title', 'Editar marcação')

@section('content')
<div class="wrap">
    <header class="page-head">
        <div>
            <h1>Editar marcação</h1>
            <p class="sub">Atualize o serviço, barbeiro ou horário da reserva.</p>
        </div>
    </header>

    <div class="page-body narrow">
        @include('partials.messages')

        <div class="form-card">
            <form action="{{ route('appointments.update', $appointment->id) }}" method="POST" data-submit-feedback>
                @csrf
                @method('PUT')

                @include('appointments._fields')

                <div class="form-actions">
                    <button class="btn btn-inline-icon" type="submit" data-loading-text="A guardar alterações…">
                        <i data-lucide="save" class="icon" aria-hidden="true"></i>
                        Guardar alterações
                    </button>
                    <a class="btn ghost" href="{{ route('appointments.index') }}">Voltar</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
