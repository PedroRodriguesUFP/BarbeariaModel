@extends('layouts.barbearia')

@section('title', 'Subscritores')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
@endpush

@php
    use App\Enums\SubscriptionStatus;
    $classe = fn (SubscriptionStatus $s) => match ($s) {
        SubscriptionStatus::Active => 'badge-confirmed',
        SubscriptionStatus::PendingPayment, SubscriptionStatus::Suspended => 'badge-pending',
        default => 'badge-cancelled',
    };
@endphp

@section('content')
<div class="wrap">
    <header class="page-head">
        <div>
            <h1>Subscritores</h1>
            <p class="sub">Estado de cada subscrição e marcações usadas este mês.</p>
        </div>
        <a class="btn" href="{{ route('admin.subscription-plans.index') }}">Planos</a>
    </header>

    <div class="page-body">
        @include('partials.messages')

        <form class="filters sub-filter" method="GET" action="{{ route('admin.subscriptions.index') }}">
            <label for="estado">Estado</label>
            <select id="estado" name="estado" onchange="this.form.submit()">
                <option value="">Todos</option>
                @foreach ($statuses as $s)
                    <option value="{{ $s->value }}" @selected($estado === $s)>{{ $s->label() }}</option>
                @endforeach
            </select>
            <noscript><button class="btn ghost" type="submit">Filtrar</button></noscript>
        </form>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Cliente</th><th>Plano</th><th>Período</th><th>Usadas (mês)</th><th>Estado</th><th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($subscriptions as $sub)
                        <tr>
                            <td>{{ $sub->user?->name }}<br><small>{{ $sub->user?->email }}</small></td>
                            <td>{{ $sub->plan?->name }}</td>
                            <td>{{ $sub->start_date->format('d/m/Y') }} – {{ $sub->end_date?->format('d/m/Y') ?? '—' }}</td>
                            <td class="num">{{ $sub->used_this_month }} / {{ $sub->plan?->cuts_per_month }}</td>
                            <td><span class="badge {{ $classe($sub->status) }}">{{ $sub->status->label() }}</span></td>
                            <td>
                                <div class="row-actions">
                                    @if ($sub->isActive())
                                        <form action="{{ route('admin.subscriptions.suspend', $sub) }}" method="POST"
                                              onsubmit="return confirm('Suspender a subscrição de {{ e($sub->user?->name) }}?')">
                                            @csrf
                                            @method('PATCH')
                                            <button class="link danger" type="submit">Suspender</button>
                                        </form>
                                    @elseif ($sub->status === SubscriptionStatus::Suspended)
                                        <form action="{{ route('admin.subscriptions.reactivate', $sub) }}" method="POST">
                                            @csrf
                                            @method('PATCH')
                                            <button class="link" type="submit">Reativar</button>
                                        </form>
                                    @else
                                        —
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="table-empty" colspan="6">Não há subscrições.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $subscriptions->links() }}
    </div>
</div>
@endsection
