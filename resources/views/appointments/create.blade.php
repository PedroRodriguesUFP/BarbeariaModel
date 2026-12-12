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

                @if ($subscription)
                    @php
                        $useSub = (bool) old('use_subscription', request()->boolean('use_subscription'));
                    @endphp
                    <div class="sub-toggle" data-sub-toggle>
                        <label class="sub-toggle__label">
                            <input type="hidden" name="use_subscription" value="0">
                            <input type="checkbox" name="use_subscription" value="1" @checked($useSub) data-sub-check>
                            Usar a minha subscrição ({{ $subscription->plan->name }})
                        </label>
                        <p class="hint" data-sub-info aria-live="polite"></p>
                        @error('use_subscription')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                @endif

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
@if ($subscription)
@php
    $subscriptionMonthsJs = collect($subscriptionMonths)->map(fn ($m) => [
        'month' => $m['month'], 'label' => $m['label'], 'quota' => $m['quota'],
        'remaining' => $m['remaining'], 'open' => $m['window_open'],
        'opens' => $m['window_opens_on']->format('d/m/Y'),
    ])->values();
@endphp
<script>
(() => {
    const box = document.querySelector('[data-sub-toggle]');
    if (!box) return;
    const check = box.querySelector('[data-sub-check]');
    const info = box.querySelector('[data-sub-info]');
    const dateInput = document.querySelector('[name="date"]');
    const price = document.getElementById('booking_summary_price');
    const submit = box.closest('form').querySelector('button[type="submit"]');
    const months = @json($subscriptionMonthsJs);
    const period = { start: @json($subscription->start_date->toDateString()), end: @json($subscription->end_date?->toDateString()) };

    const update = () => {
        submit.disabled = false;
        if (price) price.hidden = check.checked;
        if (!check.checked) { info.textContent = ''; return; }

        const d = dateInput?.value;
        if (!d) { info.textContent = 'Escolha a data para ver o saldo desse mês.'; return; }
        if (d < period.start || (period.end && d > period.end)) {
            info.textContent = 'Esta data está fora do período da subscrição.';
            submit.disabled = true;
            return;
        }
        const m = months.find((x) => x.month === d.slice(0, 7));
        if (!m) { info.textContent = ''; return; }
        if (!m.open) {
            info.textContent = `A marcação para ${m.label} só abre a ${m.opens}.`;
            submit.disabled = true;
        } else if (m.remaining <= 0) {
            info.textContent = `Já usou as ${m.quota} marcações de ${m.label}.`;
            submit.disabled = true;
        } else {
            info.textContent = `Coberta pela subscrição: ${m.remaining} de ${m.quota} restantes em ${m.label}. Sem pagamento.`;
        }
    };

    check.addEventListener('change', update);
    dateInput?.addEventListener('change', update);
    dateInput?.addEventListener('input', update);
    // O passo-a-passo do formulário muda a data por JS: volta a calcular depois de cada clique.
    box.closest('form').addEventListener('click', () => setTimeout(update));
    update();
})();
</script>
@endif
@endsection
