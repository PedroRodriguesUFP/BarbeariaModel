@extends('layouts.barbearia')

@section('title', 'Marcação em bloco')

@php
    use Carbon\CarbonImmutable;

    // Uma linha por marcação ainda disponível em cada mês do período.
    $today = CarbonImmutable::today();
    $start = CarbonImmutable::instance($subscription->start_date);
    $end = CarbonImmutable::instance($subscription->end_date ?? $subscription->start_date);
    $slots = [];
    foreach ($months as $m) {
        $first = CarbonImmutable::parse($m['month'].'-01');
        $min = max($first, $start, $today);
        $max = min($first->endOfMonth(), $end);
        if ($min->gt($max)) {
            continue;
        }
        for ($k = 0; $k < $m['remaining']; $k++) {
            $slots[] = ['label' => ucfirst($m['label']), 'min' => $min->toDateString(), 'max' => $max->toDateString()];
        }
    }
    $old = old('items');
    $barberOptions = $barbers->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'services' => $b->services->pluck('id')->all()]);
@endphp

@section('content')
<div class="wrap">
    <header class="page-head">
        <div>
            <h1>Marcação em bloco</h1>
            <p class="sub">Marque já as marcações do período ({{ $subscription->plan->cuts_per_month }} por mês). Ficam todas marcadas ou nenhuma.</p>
        </div>
        <a class="btn ghost" href="{{ route('subscriptions.show') }}">Voltar</a>
    </header>

    <div class="page-body">
        @include('partials.messages')

        @if (count($slots) === 0)
            <p class="table-empty">Já não há marcações disponíveis no período da subscrição.</p>
        @else
            <p class="hint">Deixe de fora as linhas que não quer usar agora (botão "Remover"). Pode marcar o resto mais tarde, dentro da janela de cada mês.</p>

            <form action="{{ route('subscriptions.bulk.store') }}" method="POST" data-submit-feedback data-bulk-form>
                @csrf
                <div class="table-wrap">
                    <table class="table sub-bulk">
                        <thead>
                            <tr><th>Mês</th><th>Data</th><th>Hora</th><th>Barbeiro</th><th>Serviço</th><th></th></tr>
                        </thead>
                        <tbody>
                            @foreach ($slots as $i => $slot)
                                @php $row = $old[$i] ?? []; @endphp
                                @continue(is_array($old) && ! array_key_exists($i, $old))
                                <tr data-bulk-row>
                                    <td>{{ $slot['label'] }}</td>
                                    <td>
                                        <input type="date" name="items[{{ $i }}][date]" value="{{ $row['date'] ?? '' }}"
                                               min="{{ $slot['min'] }}" max="{{ $slot['max'] }}" required
                                               aria-label="Data ({{ $slot['label'] }})">
                                        @error("items.$i.date")<p class="field-error">{{ $message }}</p>@enderror
                                    </td>
                                    <td>
                                        <input type="time" name="items[{{ $i }}][time]" value="{{ $row['time'] ?? '' }}"
                                               step="900" required aria-label="Hora">
                                        @error("items.$i.time")<p class="field-error">{{ $message }}</p>@enderror
                                    </td>
                                    <td>
                                        <select name="items[{{ $i }}][barber_id]" required aria-label="Barbeiro" data-bulk-barber>
                                            <option value="">—</option>
                                            @foreach ($barbers as $b)
                                                <option value="{{ $b->id }}" @selected(($row['barber_id'] ?? null) == $b->id)>{{ $b->name }}</option>
                                            @endforeach
                                        </select>
                                        @error("items.$i.barber_id")<p class="field-error">{{ $message }}</p>@enderror
                                    </td>
                                    <td>
                                        <select name="items[{{ $i }}][service_id]" required aria-label="Serviço" data-bulk-service>
                                            <option value="">—</option>
                                            @foreach ($services as $s)
                                                <option value="{{ $s->id }}" @selected(($row['service_id'] ?? null) == $s->id)>{{ $s->name }}</option>
                                            @endforeach
                                        </select>
                                        @error("items.$i.service_id")<p class="field-error">{{ $message }}</p>@enderror
                                        @error("items.$i")<p class="field-error">{{ $message }}</p>@enderror
                                    </td>
                                    <td><button type="button" class="link danger" data-bulk-remove>Remover</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="form-actions">
                    <button class="btn" type="submit" data-loading-text="A marcar…">Marcar tudo</button>
                    <a class="btn ghost" href="{{ route('subscriptions.show') }}">Cancelar</a>
                </div>
            </form>
        @endif
    </div>
</div>

<script>
(() => {
    const form = document.querySelector('[data-bulk-form]');
    if (!form) return;
    const barbers = @json($barberOptions);

    // Só mostra serviços que o barbeiro escolhido faz.
    const sync = (row) => {
        const b = barbers.find((x) => String(x.id) === row.querySelector('[data-bulk-barber]').value);
        row.querySelectorAll('[data-bulk-service] option[value]').forEach((opt) => {
            if (!opt.value) return;
            opt.hidden = !!b && !b.services.includes(Number(opt.value));
            if (opt.hidden && opt.selected) opt.selected = false;
        });
    };

    form.querySelectorAll('[data-bulk-row]').forEach((row) => {
        sync(row);
        row.querySelector('[data-bulk-barber]').addEventListener('change', () => sync(row));
        row.querySelector('[data-bulk-remove]').addEventListener('click', () => {
            if (form.querySelectorAll('[data-bulk-row]').length > 1) row.remove();
        });
    });
})();
</script>
@endsection
