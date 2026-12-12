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
            ->subject('Já pode marcar os cortes de '.$mes)
            ->greeting('Olá '.$notifiable->name.'!')
            ->line('Abriu hoje a marcação para '.$mes.'.')
            ->line('A sua subscrição inclui '.$this->subscription->plan->cuts_per_month.' marcações nesse mês.')
            ->action('Marcar agora', route('appointments.create', ['use_subscription' => 1]))
            ->line('As marcações não usadas num mês não passam para o seguinte.');
    }
}
