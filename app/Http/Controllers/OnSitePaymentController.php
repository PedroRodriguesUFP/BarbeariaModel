<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Appointment;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Regista um pagamento feito no local (dinheiro, MB Way, transferência).
 *
 * Existe porque uma marcação só pode ser concluída depois de paga: sem este
 * caminho, clientes sem conta (walk-in) ou que preferem pagar na barbearia
 * nunca poderiam ver a marcação concluída. O pagamento com cartão continua a
 * ser feito pelo cliente, via Stripe.
 */
class OnSitePaymentController extends Controller
{
    public function __invoke(Request $request, Appointment $appointment)
    {
        $this->authorize('recordPayment', $appointment);

        $data = $request->validate([
            'method' => [
                'required',
                // O cartão só entra via Stripe.
                Rule::enum(PaymentMethod::class)->except([PaymentMethod::Card]),
            ],
        ]);

        // Transação com bloqueio: dois cliques seguidos não criam dois pagamentos.
        $registado = DB::transaction(function () use ($appointment, $data, $request): bool {
            $locked = Appointment::with(['service', 'payments'])
                ->lockForUpdate()
                ->findOrFail($appointment->id);

            // O admin passa sempre na Policy (Gate::before): a regra tem de ser verificada aqui.
            if (! $locked->isAwaitingPayment()) {
                return false;
            }

            Payment::create([
                'appointment_id' => $locked->id,
                'subscription_id' => null,
                // payer_id é obrigatório na BD. Em marcações de clientes sem conta
                // fica o utilizador que registou o pagamento.
                'payer_id' => $locked->customer_id ?? $request->user()->id,
                'amount' => $locked->service->price,
                'method' => $data['method'],
                'status' => PaymentStatus::Paid->value,
                'paid_at' => now(),
            ]);

            return true;
        });

        if (! $registado) {
            return back()->withErrors([
                'status' => 'Esta marcação já está paga ou não está confirmada.',
            ]);
        }

        Log::info('Pagamento no local registado', [
            'appointment_id' => $appointment->id,
            'method' => $data['method'],
            'registado_por' => $request->user()->id,
        ]);

        return back()->with('success', 'Pagamento registado. Já podes concluir o serviço.');
    }
}
