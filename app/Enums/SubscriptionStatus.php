<?php

namespace App\Enums;

/**
 * Estados de uma subscrição. Os valores são os mesmos textos guardados em
 * subscriptions.status (CHECK ck_subscriptions_status).
 *
 * "Viva" = pending_payment, active ou suspended: um cliente só pode ter uma
 * subscrição viva de cada vez (RN-S07, índice uq_subscriptions_one_live_per_user).
 */
enum SubscriptionStatus: string
{
    case PendingPayment = 'pending_payment';
    case Active         = 'active';
    case Suspended      = 'suspended';
    case Cancelled      = 'cancelled';
    case Expired        = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::PendingPayment => 'Pagamento pendente',
            self::Active         => 'Ativa',
            self::Suspended      => 'Suspensa',
            self::Cancelled      => 'Cancelada',
            self::Expired        => 'Expirada',
        };
    }

    public function isLive(): bool
    {
        return in_array($this, self::live(), true);
    }

    /** @return array<int, self> */
    public static function live(): array
    {
        return [self::PendingPayment, self::Active, self::Suspended];
    }

    /** @return array<int, string> */
    public static function liveValues(): array
    {
        return array_map(fn (self $s) => $s->value, self::live());
    }
}
