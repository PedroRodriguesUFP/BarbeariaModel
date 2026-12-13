@extends('layouts.barbearia')

@section('title', 'Marcações')

@section('content')
<div class="wrap">
    <header class="page-head">
        <div>
            <h1>Marcações</h1>
            <p class="sub">Quem vem, com que barbeiro e a que horas.</p>
        </div>
        @can('create', \App\Models\Appointment::class)
            <a class="btn" href="{{ route('appointments.create') }}">Nova marcação</a>
        @endcan
    </header>

    <div class="page-body">
        @include('partials.messages')

        {{-- Filtros: vão no URL (?q=...&estado=...), por isso a paginação não os perde. --}}
        <form method="GET" action="{{ route('appointments.index') }}" class="form-card" style="margin-bottom: 1rem;">
            <div class="fields two">
                <div class="field">
                    <label for="q">Pesquisar</label>
                    <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Cliente, barbeiro ou serviço">
                </div>

                <div class="field">
                    <label for="estado">Estado</label>
                    <select id="estado" name="estado">
                        <option value="">Todos</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}" @selected(request('estado') === $status->value)>{{ $status->value }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="field">
                    <label for="data_inicio">Data desde</label>
                    <input id="data_inicio" name="data_inicio" type="date" value="{{ request('data_inicio') }}">
                </div>

                <div class="field">
                    <label for="data_fim">Data até</label>
                    <input id="data_fim" name="data_fim" type="date" value="{{ request('data_fim') }}">
                </div>

                @unless (auth()->user()->isBarber())
                    <div class="field">
                        <label for="barbeiro">Barbeiro</label>
                        <select id="barbeiro" name="barbeiro">
                            <option value="">Todos</option>
                            @foreach ($barbers as $barber)
                                <option value="{{ $barber->id }}" @selected((int) request('barbeiro') === $barber->id)>{{ $barber->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endunless

                <div class="field">
                    <label for="ordem">Ordenar por</label>
                    <select id="ordem" name="ordem">
                        <option value="data" @selected(request('ordem', 'data') === 'data')>Data</option>
                        <option value="estado" @selected(request('ordem') === 'estado')>Estado</option>
                    </select>
                </div>
            </div>

            <div class="form-actions">
                <button class="btn small" type="submit">Filtrar</button>
                <a class="btn ghost small" href="{{ route('appointments.index') }}">Limpar</a>
            </div>
        </form>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Data e hora</th>
                        <th>Cliente</th>
                        <th>Barbeiro</th>
                        <th>Serviço</th>
                        <th>Estado</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($appointments as $appointment)
                        @php($estado = $appointment->status?->value)
                        <tr>
                            <td class="num">
                                {{ $appointment->date?->format('d/m/Y') ?? '-' }}
                                @if ($appointment->time)
                                    {{ substr($appointment->time, 0, 5) }}
                                @endif
                            </td>
                            <td>{{ $appointment->customerDisplayName() }}</td>
                            <td>{{ $appointment->barber?->name ?? 'Barbeiro não encontrado' }}</td>
                            <td>{{ $appointment->service?->name ?? 'Serviço não encontrado' }}</td>
                            <td>
                                @if ($estado)
                                    @php
                                        // Popup só quando a marcação está confirmada e por pagar.
                                        $dica = null;
                                        if ($appointment->isAwaitingPayment()) {
                                            $dica = $appointment->canBePaidBy(auth()->user())
                                                ? 'Marcação confirmada: tens de pagar até '.$appointment->paymentDeadline()->format('d/m/Y H:i').'. Sem pagamento o serviço não pode ser concluído.'
                                                : 'Por pagar: só pode ser concluída depois do pagamento.';
                                        }
                                    @endphp
                                    <span
                                        class="badge badge-{{ \Illuminate\Support\Str::slug($estado) }} {{ $dica ? 'has-tip' : '' }}"
                                        @if ($dica) tabindex="0" data-tip="{{ $dica }}" @endif
                                    >{{ $estado }}</span>
                                @else
                                    -
                                @endif
                            </td>
                            <td>
                                <div class="row-actions">
                                    @can('view', $appointment)
                                        <a class="link" href="{{ route('appointments.show', $appointment) }}">Ver</a>
                                    @endcan
                                    @if ($appointment->canBePaidBy(auth()->user()))
                                        <form action="{{ route('payments.checkout', $appointment) }}" method="POST">
                                            @csrf
                                            <button class="link" type="submit">Pagar com cartão</button>
                                        </form>
                                    @endif
                                    @can('update', $appointment)
                                        <a class="link" href="{{ route('appointments.edit', $appointment) }}">Editar</a>
                                    @endcan
                                    @can('delete', $appointment)
                                        <form
                                            action="{{ route('appointments.destroy', $appointment) }}"
                                            method="POST"
                                            onsubmit="return confirm('Eliminar esta marcação?')"
                                        >
                                            @csrf
                                            @method('DELETE')
                                            <button class="link danger" type="submit">Eliminar</button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="table-empty" colspan="6">
                                Ainda não existem marcações.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $appointments->links() }}
    </div>
</div>
@endsection

@push('scripts')
<script>
    // Popup dos estados "por pagar": posicionado com JS para não ser cortado pela tabela.
    (() => {
        const tip = document.createElement('div');
        tip.className = 'tip-pop';
        tip.setAttribute('role', 'tooltip');
        tip.hidden = true;
        document.body.appendChild(tip);

        const show = (el) => {
            tip.textContent = el.dataset.tip;
            tip.hidden = false;
            const r = el.getBoundingClientRect();
            const t = tip.getBoundingClientRect();
            let top = r.top - t.height - 8;
            if (top < 4) top = r.bottom + 8;
            const left = Math.min(Math.max(4, r.left + r.width / 2 - t.width / 2), window.innerWidth - t.width - 4);
            tip.style.top = top + 'px';
            tip.style.left = left + 'px';
        };
        const hide = () => { tip.hidden = true; };

        document.querySelectorAll('.has-tip').forEach((el) => {
            el.addEventListener('mouseenter', () => show(el));
            el.addEventListener('mouseleave', hide);
            el.addEventListener('focus', () => show(el));
            el.addEventListener('blur', hide);
            el.addEventListener('click', () => (tip.hidden ? show(el) : hide())); // ecrãs tácteis
        });
        window.addEventListener('scroll', hide, { passive: true });
    })();
</script>
@endpush
