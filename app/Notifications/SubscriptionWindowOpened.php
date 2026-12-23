<?php

namespace App\Notifications;

use App\Models\Subscription;
use App\Services\SubscriptionBookingService;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Email: "já pode marcar as marcações de <mês>" (F8).
class SubscriptionWindowOpened extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Subscription $subscription,
        public CarbonImmutable $month,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mes = SubscriptionBookingService::monthLabel($this->month);

        return (new MailMessage)
            ->subject(__('Já pode marcar os cortes de :month', ['month' => $mes]))
            ->greeting(__('Olá :name!', ['name' => $notifiable->name]))
            ->line(__('Abriu hoje a marcação para :month.', ['month' => $mes]))
            ->line(__('A sua subscrição inclui :count marcações nesse mês.', [
                'count' => $this->subscription->plan->cuts_per_month,
            ]))
            ->action(__('Marcar agora'), route('appointments.create', ['use_subscription' => 1]))
            ->line(__('As marcações não usadas num mês não passam para o seguinte.'));
    }
}
