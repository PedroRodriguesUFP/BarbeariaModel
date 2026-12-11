@extends('layouts.barbearia')

@section('title', 'Editar plano')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
@endpush

@section('content')
<div class="wrap">
    <header class="page-head"><h1>Editar plano</h1></header>

    <div class="page-body narrow">
        @include('partials.messages')

        <div class="form-card">
            <form action="{{ route('admin.subscription-plans.update', $plan) }}" method="POST">
                @csrf
                @method('PUT')
                @include('admin.subscription-plans._form')

                <div class="form-actions">
                    <button class="btn" type="submit">Guardar</button>
                    <a class="btn ghost" href="{{ route('admin.subscription-plans.index') }}">Voltar</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
