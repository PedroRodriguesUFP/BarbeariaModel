@extends('layouts.barbearia')

@section('title', 'Novo plano')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
@endpush

@section('content')
<div class="wrap">
    <header class="page-head"><h1>Novo plano</h1></header>

    <div class="page-body narrow">
        @include('partials.messages')

        <div class="form-card">
            <form action="{{ route('admin.subscription-plans.store') }}" method="POST">
                @csrf
                @include('admin.subscription-plans._form')

                <div class="form-actions">
                    <button class="btn" type="submit">Criar plano</button>
                    <a class="btn ghost" href="{{ route('admin.subscription-plans.index') }}">Voltar</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
