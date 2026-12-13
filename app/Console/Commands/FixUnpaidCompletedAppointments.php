<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Enums\Status;
use App\Models\Appointment;
use Illuminate\Console\Command;

/**
 * Limpeza única de dados: marcações "concluídas" sem pagamento e sem subscrição
 * (situação que a regra "só se conclui depois de pago" passou a impedir).
 *
 * Por omissão só lista (simulação). Com --apply volta-as ao estado "confirmada",
 * para que o cliente pague ou o barbeiro registe o pagamento no local.
 */
class FixUnpaidCompletedAppointments extends Command
{
    protected $signature = 'appointments:fix-unpaid-completed {--apply : Aplica a correção (sem esta opção só lista)}';

    protected $description = 'Lista (ou repõe como confirmadas) as marcações concluídas sem pagamento nem subscrição';

    public function handle(): int
    {
        $query = Appointment::query()
            ->where('status', Status::Completed->value)
            ->whereNull('subscription_id')
            ->whereDoesntHave('payments', fn ($q) => $q->where('status', PaymentStatus::Paid->value));

        $total = (clone $query)->count();

        if ($total === 0) {
            $this->info('Nenhuma marcação concluída por pagar.');

            return self::SUCCESS;
        }

        foreach ((clone $query)->orderBy('id')->get(['id', 'date', 'time']) as $appointment) {
            $this->line("#{$appointment->id}  {$appointment->date?->format('d/m/Y')} ".substr((string) $appointment->time, 0, 5));
        }

        if (! $this->option('apply')) {
            $this->warn("{$total} marcação(ões) por corrigir. Corre com --apply para as repor como confirmadas.");

            return self::SUCCESS;
        }

        // Atualização em massa: não passa pela guarda do model (que só vigia o caminho para "concluída").
        $query->update(['status' => Status::Confirmed->value, 'updated_at' => now()]);
        $this->info("{$total} marcação(ões) repostas como confirmadas.");

        return self::SUCCESS;
    }
}
