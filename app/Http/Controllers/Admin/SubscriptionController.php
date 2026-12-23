<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Status;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\Subscription;
use Illuminate\Http\Request;

/**
 * Subscritores (F7): lista com estado e utilização do mês; suspender/reativar.
 */
class SubscriptionController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Subscription::class);

        $estado = SubscriptionStatus::tryFrom($request->string('estado')->toString());
        $monthStart = today()->startOfMonth();

        $subscriptions = Subscription::with(['user', 'plan'])
            ->withCount(['appointments as used_this_month' => fn ($q) => $q
                ->where('status', '!=', Status::Cancelled->value)
                ->whereBetween('date', [$monthStart->toDateString(), $monthStart->copy()->endOfMonth()->toDateString()]),
            ])
            ->when($estado, fn ($q) => $q->where('status', $estado->value))
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'suspended' THEN 1 WHEN 'pending_payment' THEN 2 ELSE 3 END")
            ->orderByDesc('start_date')
            ->paginate(20)
            ->withQueryString();

        $statuses = SubscriptionStatus::cases();

        return view('admin.subscriptions.index', compact('subscriptions', 'statuses', 'estado'));
    }

    public function suspend(Subscription $subscription)
    {
        $this->authorize('update', $subscription);

        if (! $subscription->isActive()) {
            return back()->with('error', __('Só uma subscrição ativa pode ser suspensa.'));
        }

        $subscription->forceFill(['status' => SubscriptionStatus::Suspended->value])->save();

        return back()->with('success', __('Subscrição suspensa.'));
    }

    public function reactivate(Subscription $subscription)
    {
        $this->authorize('update', $subscription);

        if ($subscription->status !== SubscriptionStatus::Suspended) {
            return back()->with('error', __('Só uma subscrição suspensa pode ser reativada.'));
        }

        if ($subscription->end_date !== null && $subscription->end_date->lt(today())) {
            return back()->with('error', __('O período desta subscrição já terminou: não pode ser reativada.'));
        }

        $subscription->forceFill(['status' => SubscriptionStatus::Active->value])->save();

        return back()->with('success', __('Subscrição reativada.'));
    }
}
