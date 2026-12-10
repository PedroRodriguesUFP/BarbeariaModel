<?php

namespace App\Models;

use App\Enums\BillingPeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Plano de subscrição (mensal ou anual).
 *
 * Nomes de colunas iguais ao SQL de referência (BasedeDados/sql/01_schema.sql):
 * "monthly_price" guarda o preço do período de faturação (mensal ou anual) e
 * "cuts_per_month" a quota mensal de marcações (RN-S02).
 */
class SubscriptionPlan extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'monthly_price',
        'cuts_per_month',
        'billing_period',
        'booking_window_days',
        'allows_bulk_booking',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'monthly_price'       => 'decimal:2',
            'cuts_per_month'      => 'integer',
            'billing_period'      => BillingPeriod::class,
            'booking_window_days' => 'integer',
            'allows_bulk_booking' => 'boolean',
            'active'              => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function isYearly(): bool
    {
        return $this->billing_period === BillingPeriod::Yearly;
    }

    /**
     * Último dia do período que começa em $start:
     * início + 1 mês (ou 1 ano) - 1 dia, sem "transbordar" para o mês seguinte.
     */
    public function endDateFor(CarbonInterface $start): CarbonImmutable
    {
        $start = CarbonImmutable::instance($start)->startOfDay();

        $next = $this->isYearly()
            ? $start->addYearNoOverflow()
            : $start->addMonthNoOverflow();

        return $next->subDay();
    }

    // Formato português: 25,00 €
    public function getFormattedPrice(): string
    {
        return number_format((float) $this->monthly_price, 2, ',', '.') . ' €';
    }
}
