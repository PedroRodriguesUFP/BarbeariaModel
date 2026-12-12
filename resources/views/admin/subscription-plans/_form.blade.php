{{-- Espera: ?$plan --}}
@php($plan = $plan ?? null)

<div class="fields two">
    <div class="field">
        <label for="name">Nome</label>
        <input id="name" name="name" type="text" value="{{ old('name', $plan?->name) }}" required>
    </div>

    <div class="field">
        <label for="billing_period">Período de faturação</label>
        <select id="billing_period" name="billing_period" required>
            @foreach (\App\Enums\BillingPeriod::cases() as $period)
                <option value="{{ $period->value }}" @selected(old('billing_period', $plan?->billing_period?->value ?? 'monthly') === $period->value)>
                    {{ $period->label() }}
                </option>
            @endforeach
        </select>
    </div>

    <div class="field">
        <label for="monthly_price">Preço do período (€)</label>
        <input id="monthly_price" name="monthly_price" type="number" step="0.01" min="0"
               value="{{ old('monthly_price', $plan?->monthly_price) }}" required>
        <p class="hint">Mensal: preço por mês. Anual: preço por ano.</p>
    </div>

    <div class="field">
        <label for="cuts_per_month">Marcações por mês</label>
        <input id="cuts_per_month" name="cuts_per_month" type="number" min="1" max="31"
               value="{{ old('cuts_per_month', $plan?->cuts_per_month ?? 2) }}" required>
    </div>

    <div class="field">
        <label for="booking_window_days">Janela (dias antes do mês)</label>
        <input id="booking_window_days" name="booking_window_days" type="number" min="0" max="365"
               value="{{ old('booking_window_days', $plan?->booking_window_days ?? 15) }}" required>
        <p class="hint">Quantos dias antes do início de cada mês se pode marcar para esse mês.</p>
    </div>

    <div class="field full">
        <label for="description">Descrição</label>
        <textarea id="description" name="description">{{ old('description', $plan?->description) }}</textarea>
    </div>

    <fieldset class="field full">
        <legend>Opções</legend>
        <div class="checks">
            <label>
                <input type="checkbox" name="allows_bulk_booking" value="1" @checked(old('allows_bulk_booking', $plan?->allows_bulk_booking ?? true))>
                Permite marcação em bloco
            </label>
            <label>
                <input type="checkbox" name="active" value="1" @checked(old('active', $plan?->active ?? true))>
                Ativo (visível para os clientes)
            </label>
        </div>
    </fieldset>
</div>
