@extends('layouts.barbearia')

@section('title', 'A minha subscrição')

@php
    use App\Enums\SubscriptionStatus;
    $estadoClasse = match ($subscription->status) {
        SubscriptionStatus::Active => 'badge-confirmed',
        SubscriptionStatus::PendingPayment, SubscriptionStatus::Suspended => 'badge-pending',
        default => 'badge-cancelled',
    };
    $estadosMarcacao = ['pending' => 'Pendente', 'confirmed' => 'Confirmada', 'completed' => 'Concluída', 'cancelled' => 'Cancelada'];
    $canBulk = $subscription->isActive() && $subscription->plan->allows_bulk_booking
        && collect($months)->sum('remaining') > 0;
@endphp

@section('content')
<div class="wrap">
    <header class="page-head">
        <div>
            <h1>A minha subscrição</h1>
            <p class="sub">{{ $subscription->plan->name }} · {{ $subscription->plan->getFormattedPrice() }} / {{ $subscription->plan->isYearly() ? 'ano' : 'mês' }}</p>
        </div>
        @if ($subscription->isActive())
            <div class="actions">
                <a class="btn btn-inline-icon" href="{{ route('appointments.create', ['use_subscription' => 1]) }}">
                    <i data-lucide="calendar-check" class="icon" aria-hidden="true"></i>
                    Marcar
                </a>
                @if ($canBulk)
                    <a class="btn ghost btn-inline-icon" href="{{ route('subscriptions.bulk.create') }}">
                        <i data-lucide="calendar-range" class="icon" aria-hidden="true"></i>
                        Marcar em bloco
                    </a>
                @endif
            </div>
        @endif
    </header>

    <div class="page-body">
        @include('partials.messages')

        <div class="detail">
            <dl>
                <div class="row">
                    <dt>Estado</dt>
                    <dd><span class="badge {{ $estadoClasse }}">{{ $subscription->status->label() }}</span></dd>
                </div>
                <div class="row">
                    <dt>Período</dt>
                    <dd>{{ $subscription->start_date->format('d/m/Y') }} a {{ $subscription->end_date?->format('d/m/Y') ?? '—' }}</dd>
                </div>
                <div class="row">
                    <dt>Marcações por mês</dt>
                    <dd class="plain">{{ $subscription->plan->cuts_per_month }}, com qualquer barbeiro</dd>
                </div>
            </dl>
        </div>

        @if ($subscription->status === SubscriptionStatus::PendingPayment)
            <p class="flash" role="status">O pagamento ainda não foi confirmado.
                <a class="link" href="{{ route('subscriptions.plans') }}">Concluir a compra</a></p>
        @elseif (in_array($subscription->status, [SubscriptionStatus::Expired, SubscriptionStatus::Cancelled], true))
            <p class="flash" role="status">Esta subscrição terminou.
                <a class="link" href="{{ route('subscriptions.plans') }}">Subscrever de novo</a></p>
        @elseif ($subscription->status === SubscriptionStatus::Suspended)
            <div class="errors" role="alert"><strong>A subscrição está suspensa. Contacte a barbearia.</strong></div>
        @endif

        @if (count($months))
            <h2 class="section-title">Saldo por mês</h2>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr><th>Mês</th><th>Quota</th><th>Usadas</th><th>Restantes</th><th>Janela abre em</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($months as $m)
                            <tr>
                                <td>{{ ucfirst($m['label']) }}</td>
                                <td class="num">{{ $m['quota'] }}</td>
                                <td class="num">{{ $m['used'] }}</td>
                                <td class="num"><strong>{{ $m['remaining'] }}</strong></td>
                                <td>
                                    @if ($m['window_open'])
                                        <span class="badge badge-confirmed">aberta</span>
                                    @else
                                        {{ $m['window_opens_on']->format('d/m/Y') }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <h2 class="section-title">Marcações com a subscrição</h2>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>Data</th><th>Hora</th><th>Barbeiro</th><th>Serviço</th><th>Estado</th><th>Ações</th></tr>
                </thead>
                <tbody>
                    @forelse ($appointments as $a)
                        <tr>
                            <td>{{ $a->date->format('d/m/Y') }}</td>
                            <td class="num">{{ substr((string) $a->time, 0, 5) }}</td>
                            <td>{{ $a->barber?->name }}</td>
                            <td>{{ $a->service?->name }}</td>
                            <td>
                                <span class="badge badge-{{ $a->status->value }}">{{ $estadosMarcacao[$a->status->value] ?? $a->status->value }}</span>
                                @if ($a->booked_in_bulk)<span class="badge">bloco</span>@endif
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a class="link" href="{{ route('appointments.show', $a) }}">Ver</a>
                                    @can('cancel', $a)
                                        <form action="{{ route('appointments.cancel', $a) }}" method="POST"
                                              onsubmit="return confirm('Cancelar esta marcação? A marcação volta ao saldo do mês.')">
                                            @csrf
                                            @method('PATCH')
                                            <button class="link danger" type="submit">Cancelar</button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="table-empty" colspan="6">Ainda não fez marcações com a subscrição.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
