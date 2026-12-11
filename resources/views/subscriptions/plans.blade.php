@extends('layouts.barbearia')

@section('title', 'Planos de subscrição')

@section('content')
<div class="wrap">
    <header class="page-head">
        <div>
            <h1>Subscrição</h1>
            <p class="sub">Cortes todos os meses, com qualquer barbeiro, sem pagar marcação a marcação.</p>
        </div>
    </header>

    <div class="page-body">
        @include('partials.messages')

        @if ($live && $live->status !== \App\Enums\SubscriptionStatus::PendingPayment)
            <div class="sub-empty card">
                <h2>Já tem uma subscrição</h2>
                <p>{{ $live->plan->name }} · {{ $live->status->label() }} · até {{ $live->end_date?->format('d/m/Y') }}.</p>
                <p>Só pode ter uma subscrição de cada vez.</p>
                <div class="row-actions">
                    <a class="btn" href="{{ route('subscriptions.show') }}">Ver a minha subscrição</a>
                </div>
            </div>
        @else
            @if ($live)
                <p class="flash" role="status">
                    Tem uma compra do {{ $live->plan->name }} por concluir. Escolha um plano para retomar o pagamento.
                </p>
            @endif

            @if ($plans->isEmpty())
                <p class="table-empty">Não há planos disponíveis de momento.</p>
            @else
                <div class="cards sub-plans">
                    @foreach ($plans as $plan)
                        <article class="card sub-plan {{ $plan->isYearly() ? 'is-featured' : '' }}">
                            <span class="tag">{{ $plan->billing_period->label() }}</span>
                            <h2>{{ $plan->name }}</h2>
                            <div class="price">
                                {{ $plan->getFormattedPrice() }}
                                <small>/ {{ $plan->isYearly() ? 'ano' : 'mês' }}</small>
                            </div>

                            <ul class="sub-plan__perks">
                                <li>{{ $plan->cuts_per_month }} marcações por mês, qualquer barbeiro</li>
                                <li>Marca a partir de {{ $plan->booking_window_days }} dias antes de cada mês</li>
                                @if ($plan->allows_bulk_booking)
                                    <li>Ou marca tudo de uma vez (marcação em bloco)</li>
                                @endif
                                <li>Marcações não usadas num mês não passam para o seguinte</li>
                            </ul>

                            @if (! empty($savings[$plan->id]))
                                <p class="sub-plan__saving">Poupa {{ number_format($savings[$plan->id], 2, ',', '.') }} € por ano face ao mensal.</p>
                            @endif

                            @if ($plan->description)
                                <p>{{ $plan->description }}</p>
                            @endif

                            <form class="row-actions" action="{{ route('subscriptions.store') }}" method="POST" data-submit-feedback>
                                @csrf
                                <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                                <button class="btn" type="submit" data-loading-text="A abrir o pagamento…">Subscrever</button>
                            </form>
                        </article>
                    @endforeach
                </div>
            @endif
        @endif
    </div>
</div>
@endsection
