<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BillingPeriod;
use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Gestão dos planos de subscrição (F7). Só admin (rota + policy).
 * Planos com subscrições nunca se apagam (FK RESTRICT): desativam-se.
 */
class SubscriptionPlanController extends Controller
{
    public function index()
    {
        $this->authorize('viewAny', SubscriptionPlan::class);

        $plans = SubscriptionPlan::withCount('subscriptions')
            ->orderBy('billing_period')
            ->orderBy('name')
            ->get();

        return view('admin.subscription-plans.index', compact('plans'));
    }

    public function create()
    {
        $this->authorize('create', SubscriptionPlan::class);

        return view('admin.subscription-plans.create');
    }

    public function store(Request $request)
    {
        $this->authorize('create', SubscriptionPlan::class);

        SubscriptionPlan::create($this->validated($request));

        return redirect()
            ->route('admin.subscription-plans.index')
            ->with('success', __('Plano criado.'));
    }

    public function edit(SubscriptionPlan $plan)
    {
        $this->authorize('update', $plan);

        return view('admin.subscription-plans.edit', compact('plan'));
    }

    public function update(Request $request, SubscriptionPlan $plan)
    {
        $this->authorize('update', $plan);

        $plan->update($this->validated($request, $plan));

        return redirect()
            ->route('admin.subscription-plans.index')
            ->with('success', __('Plano atualizado.'));
    }

    public function destroy(SubscriptionPlan $plan)
    {
        $this->authorize('delete', $plan);

        if ($plan->subscriptions()->exists()) {
            $plan->update(['active' => false]);

            return redirect()
                ->route('admin.subscription-plans.index')
                ->with('success', __('O plano tem subscrições, por isso foi desativado em vez de apagado.'));
        }

        $plan->delete();

        return redirect()
            ->route('admin.subscription-plans.index')
            ->with('success', __('Plano eliminado.'));
    }

    private function validated(Request $request, ?SubscriptionPlan $plan = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('subscription_plans', 'name')->ignore($plan?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'monthly_price' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'cuts_per_month' => ['required', 'integer', 'min:1', 'max:31'],
            'billing_period' => ['required', Rule::enum(BillingPeriod::class)],
            'booking_window_days' => ['required', 'integer', 'min:0', 'max:365'],
            'allows_bulk_booking' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
        ], [
            'name.required' => 'Indique o nome do plano.',
            'name.unique' => 'Já existe um plano com esse nome.',
            'monthly_price.required' => 'Indique o preço.',
            'monthly_price.min' => 'O preço não pode ser negativo.',
            'cuts_per_month.min' => 'A quota tem de ser pelo menos 1 marcação por mês.',
            'billing_period.required' => 'Escolha o período de faturação.',
            'booking_window_days.min' => 'A janela não pode ser negativa.',
        ]);

        // Checkboxes desmarcadas não vêm no pedido.
        $data['allows_bulk_booking'] = $request->boolean('allows_bulk_booking');
        $data['active'] = $request->boolean('active');

        return $data;
    }
}
