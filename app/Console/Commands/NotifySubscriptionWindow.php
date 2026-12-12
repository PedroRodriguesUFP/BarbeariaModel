<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Notifications\SubscriptionWindowOpened;
use App\Services\SubscriptionBookingService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * F8 (diário, opcional): avisa por email os subscritores ativos no dia em
 * que abre a janela de marcação (D1) de um mês do seu período.
 */
class NotifySubscriptionWindow extends Command
{
    protected $signature = 'subscriptions:notify-window';

    protected $description = 'Avisa os subscritores quando abre a janela de marcação do mês seguinte';

    public function handle(SubscriptionBookingService $bookings): int
    {
        $today = CarbonImmutable::today();
        $sent = 0;

        Subscription::active()->with(['plan', 'user'])->chunkById(200, function ($subscriptions) use ($bookings, $today, &$sent) {
            foreach ($subscriptions as $subscription) {
                // Mês cuja janela abre hoje: hoje + janela cai nesse mês (1.º dia - janela = hoje).
                $month = $today->addDays((int) $subscription->plan->booking_window_days)->startOfMonth();

                if (! $bookings->windowOpensOn($subscription, $month)->equalTo($today)) {
                    continue;
                }

                if ($bookings->quotaForMonth($subscription, $month) === 0 || $subscription->user === null) {
                    continue;
                }

                $subscription->user->notify(new SubscriptionWindowOpened($subscription, $month));
                $sent++;
            }
        });

        $this->info("Avisos enviados: {$sent}.");

        return self::SUCCESS;
    }
}
