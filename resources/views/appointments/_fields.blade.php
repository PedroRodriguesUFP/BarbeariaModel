{{-- Campos partilhados por create e edit. Espera: $barbers, $services, $customers, ?$appointment --}}
@php
    $appointment = $appointment ?? null;
    $selectedService = old('service_id', $appointment?->service_id);
    $selectedBarber = old('barber_id', $appointment?->barber_id);
    $ignoreId = $appointment?->id;

    // Construir mapa real da disponibilidade de cada barbeiro (horários semanais, bloqueios e marcações ativas)
    // sem alterar modelos, rotas ou controladores.
    $windowStart = now()->toDateString();
    $windowEnd = now()->addDays(45)->toDateString();

    $servicesMeta = $services->mapWithKeys(fn ($s) => [
        $s->id => [
            'id' => $s->id,
            'name' => $s->name,
            'duration' => (int) $s->duration_minutes,
            'price' => number_format((float) $s->price, 2, ',', ' ') . ' €',
        ],
    ]);

    $barbersAvailability = $barbers->mapWithKeys(function ($barber) use ($windowStart, $windowEnd, $ignoreId) {
        $hours = $barber->workingHours->mapWithKeys(fn ($wh) => [
            (int) $wh->day_of_week => [
                'start' => substr((string) $wh->start_time, 0, 5),
                'end' => substr((string) $wh->end_time, 0, 5),
            ],
        ]);

        $blocks = $barber->scheduleBlocks()
            ->whereDate('date', '>=', $windowStart)
            ->whereDate('date', '<=', $windowEnd)
            ->get()
            ->map(fn ($b) => [
                'date' => \Carbon\Carbon::parse($b->date)->format('Y-m-d'),
                'all_day' => (bool) $b->all_day,
                'start' => substr((string) $b->start_time, 0, 5),
                'end' => substr((string) $b->end_time, 0, 5),
            ])->values();

        $busy = $barber->appointmentsAsBarber()
            ->with('service')
            ->whereDate('date', '>=', $windowStart)
            ->whereDate('date', '<=', $windowEnd)
            ->get()
            ->filter(function ($a) use ($ignoreId) {
                if ($ignoreId !== null && (int) $a->id === (int) $ignoreId) return false;
                if ($a->isCancelled()) return false;
                return (bool) ($a->time && $a->service);
            })
            ->map(function ($a) {
                $start = \Carbon\Carbon::parse($a->date->format('Y-m-d') . ' ' . $a->time);
                $end = $start->copy()->addMinutes((int) $a->service->duration_minutes);
                return [
                    'date' => $a->date->format('Y-m-d'),
                    'start' => $start->format('H:i'),
                    'end' => $end->format('H:i'),
                ];
            })->values();

        return [
            $barber->id => [
                'id' => $barber->id,
                'name' => $barber->name,
                'hours' => $hours,
                'blocks' => $blocks,
                'busy' => $busy,
            ],
        ];
    });
@endphp

<div class="booking-stepper" aria-label="Etapas da marcação">
    <div class="booking-step is-active" data-booking-step="1">
        <span class="booking-step__num">1</span>
        <span>Serviço</span>
    </div>
    <div class="booking-step" data-booking-step="2">
        <span class="booking-step__num">2</span>
        <span>Barbeiro</span>
    </div>
    <div class="booking-step" data-booking-step="3">
        <span class="booking-step__num">3</span>
        <span>Data e Horário</span>
    </div>
</div>

<div class="booking-summary-bar" id="booking_summary_bar" aria-live="polite">
    <span id="booking_summary_text">Selecione o serviço, o barbeiro e o horário pretendido.</span>
    <strong id="booking_summary_price"></strong>
</div>

<div class="fields two">

    @if (! $appointment && auth()->user()->isAdmin())
        <div class="field full">
            <label for="customer_id">Cliente</label>
            <select id="customer_id" name="customer_id" required>
                <option value="">Escolher cliente…</option>
                @foreach ($customers as $customer)
                    <option value="{{ $customer->id }}" @selected(old('customer_id') == $customer->id)>
                        {{ $customer->name }} ({{ $customer->email }})
                    </option>
                @endforeach
            </select>
        </div>
    @endif

    <div class="field full">
        <label for="service_id">1. Serviço</label>
        <select id="service_id" name="service_id" required>
            <option value="">Escolher serviço…</option>
            @foreach ($services as $service)
                <option value="{{ $service->id }}" @selected($selectedService == $service->id)>
                    {{ $service->name }}
                    · {{ $service->duration_minutes }} min
                    · {{ number_format($service->price, 2, ',', ' ') }} €
                </option>
            @endforeach
        </select>
    </div>

    <div class="field full">
        <label for="barber_id">2. Barbeiro</label>
        <select id="barber_id" name="barber_id" required>
            <option value="">Escolher barbeiro…</option>
            @foreach ($barbers as $barber)
                <option
                    value="{{ $barber->id }}"
                    data-services="{{ $barber->services->pluck('id')->implode(',') }}"
                    @selected($selectedBarber == $barber->id)
                >
                    {{ $barber->name }}
                </option>
            @endforeach
        </select>
        <p class="hint" id="barber_hint" hidden>
            Só aparecem barbeiros habilitados para o serviço escolhido.
        </p>
    </div>

    <div class="field">
        <label for="date">3. Data</label>
        <input
            id="date" name="date" type="date"
            min="{{ now()->toDateString() }}"
            value="{{ old('date', $appointment?->date?->format('Y-m-d') ?? now()->toDateString()) }}"
            required
        >
    </div>

    <div class="field">
        <label for="time">Hora selecionada</label>
        <input
            id="time" name="time" type="time" step="900"
            value="{{ old('time', $appointment?->time ? substr($appointment->time, 0, 5) : '') }}"
            required
        >
        <p class="hint">Clique num horário livre abaixo ou ajuste manualmente.</p>
    </div>

    <div class="slot-picker-wrap" id="slot_picker_wrap">
        <div class="slot-picker-head">
            <strong id="slot_picker_title">Horários do dia</strong>
            <div class="slot-legend" aria-hidden="true">
                <span class="slot-legend__item"><span class="slot-legend__swatch slot-legend__swatch--free"></span> Disponível</span>
                <span class="slot-legend__item"><span class="slot-legend__swatch slot-legend__swatch--selected"></span> Selecionado</span>
                <span class="slot-legend__item"><span class="slot-legend__swatch slot-legend__swatch--busy"></span> Indisponível</span>
            </div>
        </div>

        <div class="slot-grid" id="slot_grid" role="group" aria-label="Horários disponíveis"></div>
        <p class="slot-empty-msg" id="slot_empty_msg">Selecione um serviço, um barbeiro e uma data para ver os horários.</p>
    </div>
</div>

<script>
    (function () {
        const serviceEl = document.getElementById('service_id');
        const barberEl = document.getElementById('barber_id');
        const dateEl = document.getElementById('date');
        const timeEl = document.getElementById('time');
        const hintEl = document.getElementById('barber_hint');
        const slotGrid = document.getElementById('slot_grid');
        const slotEmpty = document.getElementById('slot_empty_msg');
        const slotTitle = document.getElementById('slot_picker_title');
        const summaryText = document.getElementById('booking_summary_text');
        const summaryPrice = document.getElementById('booking_summary_price');
        const steps = document.querySelectorAll('[data-booking-step]');

        if (!serviceEl || !barberEl || !dateEl || !timeEl) return;

        const SERVICES = @json($servicesMeta);
        const BARBERS = @json($barbersAvailability);

        function toMinutes(hhmm) {
            if (!hhmm || !hhmm.includes(':')) return null;
            const parts = hhmm.split(':');
            return parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10);
        }

        function fromMinutes(totalMins) {
            const h = String(Math.floor(totalMins / 60)).padStart(2, '0');
            const m = String(totalMins % 60).padStart(2, '0');
            return h + ':' + m;
        }

        function filterBarbers() {
            const id = serviceEl.value;
            let selectedStillValid = barberEl.value === '';

            Array.from(barberEl.options).forEach(function (opt) {
                if (!opt.value) return;
                const ids = (opt.dataset.services || '').split(',');
                const ok = !id || ids.includes(id);
                opt.hidden = !ok;
                opt.disabled = !ok;
                if (ok && opt.value === barberEl.value) selectedStillValid = true;
            });

            if (!selectedStillValid) barberEl.value = '';
            if (hintEl) hintEl.hidden = !id;
        }

        function updateStepperAndSummary() {
            const svc = SERVICES[serviceEl.value] || null;
            const brb = BARBERS[barberEl.value] || null;
            const dt = dateEl.value;
            const tm = timeEl.value ? timeEl.value.slice(0, 5) : '';

            steps.forEach(function (step) {
                const n = step.getAttribute('data-booking-step');
                step.classList.remove('is-active', 'is-done');
                if (n === '1') {
                    step.classList.add(svc ? 'is-done' : 'is-active');
                } else if (n === '2') {
                    if (brb) step.classList.add('is-done');
                    else if (svc) step.classList.add('is-active');
                } else if (n === '3') {
                    if (svc && brb && dt && tm) step.classList.add('is-done');
                    else if (svc && brb) step.classList.add('is-active');
                }
            });

            if (!svc && !brb) {
                summaryText.textContent = 'Selecione o serviço, o barbeiro e o horário pretendido.';
                summaryPrice.textContent = '';
                return;
            }

            const parts = [];
            if (svc) parts.push(svc.name + ' (' + svc.duration + ' min)');
            if (brb) parts.push('com ' + brb.name);
            if (dt) parts.push(dt.split('-').reverse().join('/'));
            if (tm) parts.push('às ' + tm);

            summaryText.textContent = parts.join(' · ');
            summaryPrice.textContent = svc ? svc.price : '';
        }

        function renderSlots() {
            const svc = SERVICES[serviceEl.value] || null;
            const brb = BARBERS[barberEl.value] || null;
            const dateStr = dateEl.value;
            const currentTime = timeEl.value ? timeEl.value.slice(0, 5) : '';

            slotGrid.innerHTML = '';

            if (!svc || !brb || !dateStr) {
                slotTitle.textContent = 'Horários do dia';
                slotEmpty.hidden = false;
                slotEmpty.textContent = 'Selecione um serviço, um barbeiro e uma data para ver os horários.';
                updateStepperAndSummary();
                return;
            }

            const dateObj = new Date(dateStr + 'T12:00:00');
            const dow = dateObj.getDay(); // 0 = domingo .. 6 = sábado
            const work = brb.hours ? brb.hours[dow] : null;

            slotTitle.textContent = 'Horários de ' + brb.name + ' · ' + dateStr.split('-').reverse().join('/');

            if (!work) {
                slotEmpty.hidden = false;
                slotEmpty.textContent = 'O barbeiro não tem horário de atendimento definido neste dia da semana.';
                updateStepperAndSummary();
                return;
            }

            const dayBlocks = (brb.blocks || []).filter(function (b) { return b.date === dateStr; });
            if (dayBlocks.some(function (b) { return b.all_day; })) {
                slotEmpty.hidden = false;
                slotEmpty.textContent = 'O barbeiro tem o dia inteiro bloqueado nesta data.';
                updateStepperAndSummary();
                return;
            }

            const dayBusy = (brb.busy || []).filter(function (a) { return a.date === dateStr; });
            const workStart = toMinutes(work.start);
            const workEnd = toMinutes(work.end);
            const duration = svc.duration;
            const stepMins = 15;

            const now = new Date();
            const todayStr = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
            const nowMins = now.getHours() * 60 + now.getMinutes();

            let count = 0;

            for (let start = workStart; start + duration <= workEnd; start += stepMins) {
                const end = start + duration;
                const label = fromMinutes(start);

                let unavailableReason = '';

                if (dateStr === todayStr && start <= nowMins) {
                    unavailableReason = 'Já passou';
                }

                if (!unavailableReason) {
                    for (let i = 0; i < dayBlocks.length; i++) {
                        const bStart = toMinutes(dayBlocks[i].start);
                        const bEnd = toMinutes(dayBlocks[i].end);
                        if (start < bEnd && end > bStart) {
                            unavailableReason = 'Bloqueado';
                            break;
                        }
                    }
                }

                if (!unavailableReason) {
                    for (let j = 0; j < dayBusy.length; j++) {
                        const aStart = toMinutes(dayBusy[j].start);
                        const aEnd = toMinutes(dayBusy[j].end);
                        if (start < aEnd && end > aStart) {
                            unavailableReason = 'Ocupado';
                            break;
                        }
                    }
                }

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'slot-btn';

                if (unavailableReason) {
                    btn.disabled = true;
                    btn.classList.add('is-unavailable');
                    btn.title = label + ' — ' + unavailableReason;
                    btn.innerHTML = '<span>' + label + '</span><span class="slot-btn__sub">' + unavailableReason + '</span>';
                } else {
                    if (currentTime === label) {
                        btn.classList.add('is-selected');
                        btn.setAttribute('aria-pressed', 'true');
                    } else {
                        btn.setAttribute('aria-pressed', 'false');
                    }
                    btn.innerHTML = '<span>' + label + '</span><span class="slot-btn__sub">Livre</span>';
                    btn.addEventListener('click', function () {
                        timeEl.value = label;
                        renderSlots();
                    });
                }

                slotGrid.appendChild(btn);
                count++;
            }

            if (count === 0) {
                slotEmpty.hidden = false;
                slotEmpty.textContent = 'Não existem intervalos suficientes neste dia para a duração deste serviço.';
            } else {
                slotEmpty.hidden = true;
            }

            updateStepperAndSummary();
        }

        serviceEl.addEventListener('change', function () {
            filterBarbers();
            renderSlots();
        });

        barberEl.addEventListener('change', renderSlots);
        dateEl.addEventListener('change', renderSlots);
        timeEl.addEventListener('input', renderSlots);
        timeEl.addEventListener('change', renderSlots);

        filterBarbers();
        renderSlots();
    })();
</script>
