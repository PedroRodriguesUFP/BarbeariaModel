<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Subscrição de um cliente a um plano (RN-S06, RN-S07).
 *
 * Só subscrições "active" recebem marcações e só dentro de [start_date, end_date].
 * A quota mensal, a janela e o bloco são impostos pelo trigger RN05 na BD.
 */
class Subscription extends Model
{
    use HasFactory;

    // 'status' fica de fora do $fillable de propósito: só o serviço/webhook o altera.
    protected $fillable = [
        'user_id',
        'subscription_plan_id',
        'start_date',
        'end_date',
    ];

    protected function casts(): array
    {
        return [
            'status'       => SubscriptionStatus::class,
            'start_date'   => 'date',
            'end_date'     => 'date',
            'cancelled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    // ------------------------------------------------------------------
    // Scopes
    // ------------------------------------------------------------------

    public function scopeLive(Builder $query): void
    {
        $query->whereIn('status', SubscriptionStatus::liveValues());
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', SubscriptionStatus::Active->value);
    }

    // ------------------------------------------------------------------
    // Estado
    // ------------------------------------------------------------------

    public function isActive(): bool
    {
        return $this->status === SubscriptionStatus::Active;
    }

    public function isLive(): bool
    {
        return $this->status?->isLive() ?? false;
    }
}
