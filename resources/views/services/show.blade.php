@extends('layouts.barbearia')

@section('title', $service->name)

@php
    $categorias = [
        'hair' => 'Cabelo',
        'beard' => 'Barba',
        'hair and beard' => 'Cabelo e barba',
        'fade' => 'Fade',
        'coloring' => 'Coloração',
    ];
    $categoria = $service->category->value;
@endphp

@section('content')
<div class="wrap">
    <header class="page-head">
        <div>
            <h1>{{ $service->name }}</h1>
            <p class="sub">{{ $categorias[$categoria] ?? $categoria }}</p>
        </div>
        <div class="actions">
            @auth
                @if (auth()->user()->can('create', \App\Models\Appointment::class))
                    <a class="btn btn-inline-icon" href="{{ route('appointments.create') }}">
                        <i data-lucide="calendar-check" class="icon" aria-hidden="true"></i>
                        Marcar este serviço
                    </a>
                @endif
            @else
                <a class="btn btn-inline-icon" href="{{ route('login') }}">
                    <i data-lucide="calendar-check" class="icon" aria-hidden="true"></i>
                    Entrar para marcar
                </a>
            @endauth

            @can('update', $service)
                <a class="btn ghost" href="{{ route('services.edit', $service) }}">Editar</a>
            @endcan
            <a class="btn ghost" href="{{ route('services.index') }}">Voltar</a>
        </div>
    </header>

    <x-service-carousel :service="$service" />

    <div class="page-body narrow">
        <div class="detail" data-tilt>
            <dl>
                <div class="row">
                    <dt>Preço</dt>
                    <dd class="big lift-far">{{ number_format($service->price, 2, ',', ' ') }} €</dd>
                </div>
                <div class="row">
                    <dt>Duração</dt>
                    <dd class="lift">
                        <i data-lucide="clock" class="icon icon--sm" aria-hidden="true"></i>
                        {{ $service->duration_minutes }} min
                    </dd>
                </div>
                <div class="row">
                    <dt>Categoria</dt>
                    <dd class="lift">{{ $categorias[$categoria] ?? $categoria }}</dd>
                </div>
                <div class="row">
                    <dt>Descrição</dt>
                    <dd class="plain lift">{{ $service->description ?: '-' }}</dd>
                </div>
            </dl>
        </div>
    </div>
</div>
@endsection
