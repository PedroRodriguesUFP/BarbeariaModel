@extends('layouts.barbearia')

@section('title', 'Planos de subscrição')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
@endpush

@section('content')
<div class="wrap">
    <header class="page-head">
        <div>
            <h1>Planos de subscrição</h1>
            <p class="sub">Preço, quota mensal, janela de marcação e bloco.</p>
        </div>
        <div class="actions">
            <a class="btn ghost" href="{{ route('admin.subscriptions.index') }}">Subscritores</a>
            <a class="btn" href="{{ route('admin.subscription-plans.create') }}">Novo plano</a>
        </div>
    </header>

    <div class="page-body">
        @include('partials.messages')

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Nome</th><th>Período</th><th>Preço</th><th>Marcações/mês</th>
                        <th>Janela</th><th>Bloco</th><th>Subscrições</th><th>Estado</th><th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($plans as $plan)
                        <tr>
                            <td>{{ $plan->name }}</td>
                            <td>{{ $plan->billing_period->label() }}</td>
                            <td class="num">{{ $plan->getFormattedPrice() }}</td>
                            <td class="num">{{ $plan->cuts_per_month }}</td>
                            <td class="num">{{ $plan->booking_window_days }} dias</td>
                            <td>{{ $plan->allows_bulk_booking ? 'sim' : 'não' }}</td>
                            <td class="num">{{ $plan->subscriptions_count }}</td>
                            <td>
                                <span class="badge {{ $plan->active ? 'badge-confirmed' : 'badge-cancelled' }}">
                                    {{ $plan->active ? 'ativo' : 'inativo' }}
                                </span>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a class="link" href="{{ route('admin.subscription-plans.edit', $plan) }}">Editar</a>
                                    <form action="{{ route('admin.subscription-plans.destroy', $plan) }}" method="POST"
                                          onsubmit="return confirm('{{ $plan->subscriptions_count ? 'Desativar' : 'Eliminar' }} {{ e($plan->name) }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="link danger" type="submit">{{ $plan->subscriptions_count ? 'Desativar' : 'Eliminar' }}</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="table-empty" colspan="9">Ainda não existem planos.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
