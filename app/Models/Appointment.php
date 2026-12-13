<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\Status;
use App\Enums\UserRole;
use Carbon\Carbon;
use DateTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Marcação de um serviço com um barbeiro, a uma data e hora.
 *
 * Ciclo de vida do estado (ver Status):
 *   Pending -> Confirmed -> Completed
 *   Pending ou Confirmed -> Cancelled
 *
 * Clientes sem conta (walk-in) não têm customer_id: ficam com
 * walk_in_name e walk_in_phone.
 */
class Appointment extends Model
{
    use HasFactory;

    // 
    protected $fillable = [
        'date',
        'time',
        'status',
        'customer_id',
        'walk_in_name',
        'walk_in_phone',
        'service_id',
        'barber_id',
    ];

    // Última linha de defesa: seja qual for o caminho (controlador, API, tinker),
    // uma marcação não passa a "concluída" sem pagamento nem subscrição.
    // Só vigia a transição; marcações já criadas como concluídas (factories,
    // importações) não passam por aqui.
    protected static function booted(): void
    {
        static::updating(function (Appointment $appointment): void {
            if (
                $appointment->isDirty('status')
                && $appointment->status === Status::Completed
                && $appointment->requiresPayment()
                && ! $appointment->payments()
                    ->where('status', PaymentStatus::Paid->value)
                    ->exists()
            ) {
                throw new \DomainException('A marcação só pode ser concluída depois de paga.');
            }
        });
    }

    //converte os campos date e status  para os tipos corretos
    protected function casts(): array
    {
        return [
            'date' => 'date', // converte para um objeto data laravel
            'booked_in_bulk' => 'boolean',
            'status' => Status::class, // converte para o enum Status
        ];
    }

    // Retorna o dono da marcação.
    public function customer(): BelongsTo
    {
    return $this->belongsTo(
        User::class, 
        'customer_id' // foreign key na tabela users
    );
    }

    // Barbeiro da marcação.
    public function barber(): BelongsTo
    {
    return $this->belongsTo(
        User::class,
        'barber_id' // foreign key´do barbeiro na tabela users
    );
    }

    // Subscrição que cobre a marcação (null = marcação avulsa).
    // subscription_id e booked_in_bulk não estão no $fillable: só o
    // SubscriptionBookingService (F3) os define.
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    // Serviço marcado.
    public function service(): BelongsTo
    {
        return $this->belongsTo(
            Service::class, 
            'service_id' // foreign key do serviço na tabela services
        );
    }

    // Pagamentos feitos para esta marcação.
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    // Avaliações desta marcação (uma ao barbeiro e uma ao serviço).
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    // ------------------------------------------------------------------
    // Escopos: filtros com nome, reutilizáveis nas listagens
    // ------------------------------------------------------------------

    // O que cada utilizador pode ver: o cliente só as suas, o barbeiro só as
    // que tem a seu cargo, o admin vê todas.
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->role === UserRole::Client) {
            $query->where('customer_id', $user->id);
        } elseif ($user->role === UserRole::Barber) {
            $query->where('barber_id', $user->id);
        }
    }

    // Pesquisa livre: nome do cliente, do barbeiro, do serviço
    // ou do cliente sem conta (walk-in).
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if ($term === null || $term === '') {
            return;
        }

        $like = '%' . $term . '%';

        $query->where(function (Builder $q) use ($like) {
            $q->whereHas('customer', fn (Builder $c) => $c->whereLike('name', $like))
                ->orWhereHas('barber', fn (Builder $b) => $b->whereLike('name', $like))
                ->orWhereHas('service', fn (Builder $s) => $s->whereLike('name', $like))
                ->orWhereLike('walk_in_name', $like);
        });
    }

    // Só as marcações com este estado (null = sem filtro).
    public function scopeWithStatus(Builder $query, ?Status $status): void
    {
        if ($status !== null) {
            $query->where('status', $status->value);
        }
    }

    // ------------------------------------------------------------------
    // Criar e atualizar
    // ------------------------------------------------------------------

    // Cria uma marcação nova, sempre como pendente.
    public function makeAppointment(
    DateTime $date,
    string $customerId,
    string $serviceId,
    string $barberId,
    ?string $time = null // hora opcional
    ): void {
        $this->date        = $date;
        $this->status      = Status::Pending;
        $this->customer_id = $customerId;
        $this->service_id  = $serviceId;
        $this->barber_id   = $barberId;

        if ($time !== null) {
            $this->time = $time;
        }

        $this->save();
    }

    // Atualiza os dados da marcação. O estado não muda aqui.
    public function updateAppointment(
        DateTime $newDate,
        string $newCustomerId,
        string $newServiceId,
        string $newBarberId,
        ?string $newTime = null
    ): void {
        $this->date        = $newDate;
        $this->customer_id = $newCustomerId;
        $this->service_id  = $newServiceId;
        $this->barber_id   = $newBarberId;

        if ($newTime !== null) {
            $this->time = $newTime;
        }

        $this->save();
    }

    // ------------------------------------------------------------------
    // Estado
    // ------------------------------------------------------------------

    public function isPending(): bool
    {
        return $this->status === Status::Pending;
    }

    public function isConfirmed(): bool
    {
        return $this->status === Status::Confirmed;
    }

    public function isCancelled(): bool
    {
        return $this->status === Status::Cancelled;
    }

    public function isCompleted(): bool
    {
        return $this->status === Status::Completed;
    }

    // Só se confirma o que está pendente.
    public function canBeConfirmed(): bool
    {
        return $this->isPending();
    }

    // Só se conclui o que está confirmado E pago (ou coberto por subscrição).
    // Regra de negócio: nunca pode existir uma marcação concluída por pagar.
    public function canBeCompleted(): bool
    {
        return $this->isConfirmed()
            && (! $this->requiresPayment() || $this->isPaid());
    }

    // Só se cancela o que ainda está em aberto.
    public function canBeCancelled(): bool
    {
        return $this->isPending() || $this->isConfirmed();
    }

    // Muda o estado diretamente, sem verificar a transição.
    public function updateStatus(Status $newStatus): void
    {
        $this->status = $newStatus;
        $this->save();
    }

    // Os três métodos abaixo verificam o estado de partida e lançam
    // uma exceção se a mudança não for permitida.

    // Pendente -> Confirmada.
    public function confirmAppointment(): void
    {
        if (! $this->canBeConfirmed()) {
            throw new \Exception('The appointment cannot be confirmed.');
        }

        $this->status = Status::Confirmed;
        $this->save();
    }

    // Confirmada -> Concluída.
    public function completeAppointment(): void
    {
        if (! $this->canBeCompleted()) {
            throw new \Exception('The appointment cannot be completed.');
        }

        $this->status = Status::Completed;
        $this->save();
    }

    // Pendente ou Confirmada -> Cancelada.
    public function cancelAppointment(): void
    {
        if (! $this->canBeCancelled()) {
            throw new \Exception('The appointment cannot be cancelled.');
        }

        $this->status = Status::Cancelled;
        $this->save();
    }

    // ------------------------------------------------------------------
    // Pagamento
    // ------------------------------------------------------------------

    // A marcação já tem algum pagamento com estado "paid"?
    public function isPaid(): bool
    {
        return $this->payments->contains('status', PaymentStatus::Paid->value);
    }

    // Este utilizador pode pagar esta marcação agora?
    // Tem de ser o cliente dela, e ela não pode estar cancelada, paga nem coberta
    // por subscrição.
    public function canBePaidBy(User $user): bool
    {
        return $this->customer_id !== null
            && ! $this->isCoveredBySubscription()
            && (int) $this->customer_id === (int) $user->id
            && ! $this->isPaid();
    }

    // A marcação só se conclui depois de paga, a não ser que a subscrição a cubra.
    public function requiresPayment(): bool
    {
        return ! $this->isCoveredBySubscription();
    }

    // Confirmada, sem subscrição e por pagar. Nesta situação o cliente pode pagar
    // online e o barbeiro (ou o admin) pode registar o pagamento feito no local
    // (dinheiro, MB Way, transferência). Esse registo é o único caminho para
    // clientes sem conta (walk-in), que não pagam online.
    public function isAwaitingPayment(): bool
    {
        return $this->isConfirmed()
            && $this->requiresPayment()
            && ! $this->isPaid();
    }

    // Prazo para pagar: o início da marcação.
    public function paymentDeadline(): Carbon
    {
        return Carbon::parse($this->date->toDateString().' '.($this->time ?: '00:00:00'));
    }

    // Coberta por subscrição: não gera pagamento (RN-S09).
    public function isCoveredBySubscription(): bool
    {
        return $this->subscription_id !== null;
    }

    // verifica se o cliente é um walk-in (sem conta)

    // ------------------------------------------------------------------
    // Cliente sem conta (walk-in)
    // ------------------------------------------------------------------

    public function isWalkIn(): bool
    {
        return $this->customer_id === null;
    }

    // Nome a mostrar: o da conta, o nome escrito à mão, ou um texto genérico.
    public function customerDisplayName(): string
    {
        if ($this->customer) {
            return $this->customer->name;
        }

// Se não houver cliente associado, retorna o nome do walk-in.
        return $this->walk_in_name ?? 'Walk-in';
    }
}
