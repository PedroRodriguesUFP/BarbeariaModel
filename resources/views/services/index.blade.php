@extends('layouts.barbearia')

@section('title', 'Serviços')

@php
    $categorias = [
        'hair' => 'Cabelo',
        'beard' => 'Barba',
        'hair and beard' => 'Cabelo e barba',
        'fade' => 'Fade',
        'coloring' => 'Coloração',
    ];
@endphp

@section('content')
<div class="wrap">
    <header class="page-head">
        <div>
            <h1>Serviços</h1>
            <p class="sub">Preço e duração de cada serviço.</p>
        </div>
        @can('create', \App\Models\Service::class)
            <a class="btn btn-inline-icon" href="{{ route('services.create') }}">
                <i data-lucide="plus" class="icon" aria-hidden="true"></i>
                Novo serviço
            </a>
        @endcan
    </header>

    <div class="page-body">
        @include('partials.messages')

        <form method="GET" action="{{ route('services.index') }}" class="form-card" style="margin-bottom: 1rem;">
            <div class="fields two">
                <div class="field">
                    <label for="q">Pesquisar serviço</label>
                    <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Nome do serviço">
                </div>

                <div class="field">
                    <label for="barbeiro">Barbeiro</label>
                    <select id="barbeiro" name="barbeiro">
                        <option value="">Todos</option>
                        @foreach ($barbers as $barber)
                            <option value="{{ $barber->id }}" @selected((int) request('barbeiro') === $barber->id)>{{ $barber->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="field">
                    <label for="ordem">Ordenar por</label>
                    <select id="ordem" name="ordem">
                        <option value="nome" @selected($ordem === 'nome')>Nome</option>
                        <option value="preco" @selected($ordem === 'preco')>Preço</option>
                    </select>
                </div>
            </div>

            <div class="form-actions">
                <button class="btn small" type="submit">Filtrar</button>
                <a class="btn ghost small" href="{{ route('services.index') }}">Limpar</a>
            </div>
        </form>

        @if ($services->isEmpty())
            <p class="empty">
                Ainda não existem serviços.
                @can('create', \App\Models\Service::class)
                    <a href="{{ route('services.create') }}">Adicionar o primeiro serviço</a>
                @endcan
            </p>
        @else
            <div class="cards" data-stagger-group>
                @foreach ($services as $service)
                    @php($categoria = $service->category->value)
                    <article class="card service-card" data-no-tilt data-stagger-item>
                        <x-service-carousel :service="$service" compact />

                        <div class="service-card__top">
                            <span class="service-card__category">
                                <i data-lucide="scissors" class="icon icon--sm" aria-hidden="true"></i>
                                {{ $categorias[$categoria] ?? $categoria }}
                            </span>
                            <span class="service-card__duration">
                                <i data-lucide="clock" class="icon icon--sm" aria-hidden="true"></i>
                                {{ $service->duration_minutes }} min
                            </span>
                        </div>

                        <h2>{{ $service->name }}</h2>

                        @if ($service->description)
                            <p class="service-card__desc">{{ \Illuminate\Support\Str::limit($service->description, 100) }}</p>
                        @endif

                        <div class="service-card__price-row">
                            <span class="price">{{ number_format($service->price, 2, ',', ' ') }} €</span>
                            <div class="row-actions" style="padding-top: 0; margin-top: 0;">
                                <a class="link" href="{{ route('services.show', $service) }}">Ver</a>
                                @can('update', $service)
                                    <a class="link" href="{{ route('services.edit', $service) }}">Editar</a>
                                @endcan
                                @can('delete', $service)
                                    <form
                                        action="{{ route('services.destroy', $service) }}"
                                        method="POST"
                                        onsubmit="return confirm('Eliminar este serviço?')"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <button class="link danger" type="submit">Eliminar</button>
                                    </form>
                                @endcan
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif

        {{ $services->links() }}
    </div>
</div>
@endsection
