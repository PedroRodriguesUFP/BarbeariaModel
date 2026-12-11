<?php

namespace App\Console\Commands;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use Illuminate\Console\Command;

/**
 * F8 (diário): fecha subscrições cujo período acabou e limpa compras
 * abandonadas.
 *  - active/suspended com end_date < hoje  -> expired;
 *  - pending_payment sem pagamentos há mais de 24 h -> apagada
 *    (a sessão da Stripe expira em 23 h, por isso já não pode ser paga).
 */
class ExpireSubscriptions extends Command
{
    protected $signature = 'subscriptions:expire';

    protected $description = 'Expira subscrições terminadas e apaga compras pendentes com mais de 24 h';

    public function handle(): int
    {
        $expired = Subscription::query()
            ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Suspended->value])
            ->whereNotNull('end_date')
            ->whereDate('end_date', '<', today())
            ->update(['status' => SubscriptionStatus::Expired->value, 'updated_at' => now()]);

        $abandoned = Subscription::query()
            ->where('status', SubscriptionStatus::PendingPayment->value)
            ->where('created_at', '<', now()->subDay())
            ->whereDoesntHave('payments')
            ->delete();

        $this->info("Expiradas: {$expired}. Pendentes apagadas: {$abandoned}.");

        return self::SUCCESS;
    }
}
