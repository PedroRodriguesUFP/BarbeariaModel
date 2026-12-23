<?php

namespace App\Enums;

/**
 * Período de faturação de um plano de subscrição (RN-S01).
 * Os valores são os mesmos textos guardados em subscription_plans.billing_period.
 */
enum BillingPeriod: string
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    public function label(): string
    {
        return match ($this) {
            self::Monthly => __('Mensal'),
            self::Yearly => __('Anual'),
        };
    }
}
