<?php

namespace App\Services;

use App\Enums\Status;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regras de marcação com subscrição (F3).
 *
 * É o único sítio da aplicação com a lógica de quota (RN-S02/RN-S03),
 * janela (D1), bloco (D2) e período (RN-S06). Os controllers só chamam
 * este serviço.
 *
 * A aplicação valida aqui com mensagens em português, mas a base de dados
 * (trigger RN05) continua a ser a última barreira: qualquer erro BQ00x,
 * 23505 ou 23503 que escape é traduzido para um erro de validação, nunca
 * para um HTTP 500.
 *
 * "Mês" = mês de calendário da data da marcação (D3), igual ao trigger.
 */
class SubscriptionBookingService
{
    // Mensagens por código de erro da BD (trigger RN05 e restrições).
    private const DB_ERRORS = [
        'BQ001' => 'Já usou todas as marcações da sua subscrição neste mês.',
        'BQ002' => 'A sua subscrição não está ativa.',
        'BQ003' => 'A data escolhida está fora do período da sua subscrição.',
        'BQ006' => 'A janela de marcação para esse mês ainda não abriu.',
        'BQ007' => 'O seu plano não permite marcação em bloco.',
        '23505' => 'Já existe um registo igual (por exemplo, outra subscrição ativa).',
        '23503' => 'O barbeiro escolhido não está habilitado para este serviço.',
    ];

    private ?CarbonImmutable $today = null;

    /**
     * Fixa o "hoje" (testes). Sem isto usa-se today() da aplicação,
     * que também respeita Carbon::setTestNow().
     */
    public function setToday(?CarbonInterface $today): static
    {
        $this->today = $today ? CarbonImmutable::instance($today)->startOfDay() : null;

        return $this;
    }

    public function today(): CarbonImmutable
    {
        return $this->today ?? CarbonImmutable::today();
    }

    // ------------------------------------------------------------------
    // Quota (RN-S02, RN-S03, D3)
    // ------------------------------------------------------------------

    // Quota do mês: a do plano se o mês tocar no período da subscrição, senão 0.
    public function quotaForMonth(Subscription $s, CarbonInterface $month): int
    {
        $start = CarbonImmutable::instance($month)->startOfMonth();
        $end = $start->endOfMonth();

        if ($end->lt($s->start_date->copy()->startOfDay())) {
            return 0;
        }

        if ($s->end_date !== null && $start->gt($s->end_date->copy()->startOfDay())) {
            return 0;
        }

        return (int) $s->plan->cuts_per_month;
    }

    // Marcações não canceladas da subscrição no mês de calendário de $month.
    public function usedInMonth(Subscription $s, CarbonInterface $month, ?int $ignoreAppointmentId = null): int
    {
        $start = CarbonImmutable::instance($month)->startOfMonth();

        return Appointment::query()
            ->where('subscription_id', $s->id)
            ->where('status', '!=', Status::Cancelled->value)
            ->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->when($ignoreAppointmentId, fn ($q) => $q->where('id', '!=', $ignoreAppointmentId))
            ->count();
    }

    public function remainingInMonth(Subscription $s, CarbonInterface $month): int
    {
        return max(0, $this->quotaForMonth($s, $month) - $this->usedInMonth($s, $month));
    }

    // ------------------------------------------------------------------
    // Janela (D1)
    // ------------------------------------------------------------------

    // Dia em que abre a marcação para o mês de $appointmentDate:
    // primeiro dia desse mês menos booking_window_days (igual a fn_subscription_window_open).
    public function windowOpensOn(Subscription $s, CarbonInterface $appointmentDate): CarbonImmutable
    {
        return CarbonImmutable::instance($appointmentDate)
            ->startOfMonth()
            ->subDays((int) $s->plan->booking_window_days);
    }

    public function canBookInWindow(Subscription $s, CarbonInterface $date, ?CarbonInterface $today = null): bool
    {
        $today = $today ? CarbonImmutable::instance($today)->startOfDay() : $this->today();

        return $today->gte($this->windowOpensOn($s, $date));
    }

    // ------------------------------------------------------------------
    // Marcar
    // ------------------------------------------------------------------

    /**
     * Marcação normal (dentro da janela) coberta pela subscrição.
     *
     * @param  array{date: string, time: string, barber_id: int|string, service_id: int|string}  $data
     *
     * @throws ValidationException
     */
    public function book(Subscription $s, array $data): Appointment
    {
        $date = CarbonImmutable::parse($data['date'])->startOfDay();
        $time = substr((string) $data['time'], 0, 5);

        return $this->guard(function () use ($s, $data, $date, $time) {
            return DB::transaction(function () use ($s, $data, $date, $time) {
                // Serializa marcações concorrentes da mesma subscrição (o trigger faz o mesmo).
                $s = Subscription::with('plan')->lockForUpdate()->findOrFail($s->id);

                $this->ensureActive($s);
                $this->ensureInPeriod($s, $date, 'date');

                if (! $this->canBookInWindow($s, $date)) {
                    $this->fail('date', $this->windowMessage($s, $date));
                }

                if ($this->usedInMonth($s, $date) >= $this->quotaForMonth($s, $date)) {
                    $this->fail('date', $this->quotaMessage($s, $date));
                }

                [$barber, $service] = $this->resolveBarberAndService($data);
                $this->ensureAvailable($barber, $service, $date, $time, 'time');

                return $this->createAppointment($s, $barber, $service, $date, $time, false);
            });
        });
    }

    /**
     * Marcação em bloco (D2): todas ou nenhuma.
     *
     * Ignora a janela D1, mas nunca a quota mensal nem o período.
     * Os erros vêm com a chave "items.N.campo" para a UI saber qual linha falhou.
     *
     * @param  array<int, array{date: string, time: string, barber_id: int|string, service_id: int|string}>  $items
     * @return Collection<int, Appointment>
     *
     * @throws ValidationException
     */
    public function bookBulk(Subscription $s, array $items): Collection
    {
        $items = array_values($items);

        if ($items === []) {
            $this->fail('items', 'Escolha pelo menos uma marcação.');
        }

        return $this->guard(function () use ($s, $items) {
            return DB::transaction(function () use ($s, $items) {
                $s = Subscription::with('plan')->lockForUpdate()->findOrFail($s->id);

                $this->ensureActive($s, 'items');

                if (! $s->plan->allows_bulk_booking) {
                    $this->fail('items', 'O seu plano não permite marcação em bloco.');
                }

                $parsed = [];
                $perMonth = [];
                $seen = [];

                foreach ($items as $i => $item) {
                    $key = "items.$i";

                    if (empty($item['date']) || empty($item['time']) || empty($item['barber_id']) || empty($item['service_id'])) {
                        $this->fail($key, 'Linha '.($i + 1).': preencha data, hora, barbeiro e serviço.');
                    }

                    try {
                        $date = CarbonImmutable::parse($item['date'])->startOfDay();
                    } catch (\Throwable) {
                        $this->fail("$key.date", 'Linha '.($i + 1).': data inválida.');
                    }

                    $time = substr((string) $item['time'], 0, 5);

                    if (! preg_match('/^\d{2}:\d{2}$/', $time)) {
                        $this->fail("$key.time", 'Linha '.($i + 1).': a hora tem de estar no formato HH:MM.');
                    }

                    if ($date->lt($this->today())) {
                        $this->fail("$key.date", 'Linha '.($i + 1).': a data não pode ser anterior a hoje.');
                    }

                    $this->ensureInPeriod($s, $date, "$key.date", $i);

                    [$barber, $service] = $this->resolveBarberAndService($item, $key, $i);

                    // Duas linhas do bloco não podem ocupar o mesmo barbeiro ao mesmo tempo.
                    $startMin = $this->minutes($time);
                    $endMin = $startMin + (int) $service->duration_minutes;
                    foreach ($seen as $other) {
                        if ($other['barber'] === $barber->id
                            && $other['date'] === $date->toDateString()
                            && $startMin < $other['end'] && $endMin > $other['start']) {
                            $this->fail("$key.time", 'Linha '.($i + 1).': choca com a linha '.($other['line']).' (mesmo barbeiro, mesma hora).');
                        }
                    }
                    $seen[] = ['barber' => $barber->id, 'date' => $date->toDateString(), 'start' => $startMin, 'end' => $endMin, 'line' => $i + 1];

                    $this->ensureAvailable($barber, $service, $date, $time, "$key.time", $i);

                    $monthKey = $date->format('Y-m');
                    $perMonth[$monthKey] = ($perMonth[$monthKey] ?? 0) + 1;

                    if ($this->usedInMonth($s, $date) + $perMonth[$monthKey] > $this->quotaForMonth($s, $date)) {
                        $this->fail("$key.date", 'Linha '.($i + 1).': '.$this->quotaMessage($s, $date));
                    }

                    $parsed[] = compact('barber', 'service', 'date', 'time');
                }

                return collect($parsed)->map(fn (array $p, int $i) => $this->guard(
                    fn () => $this->createAppointment($s, $p['barber'], $p['service'], $p['date'], $p['time'], true),
                    "items.$i"
                ));
            });
        });
    }

    /**
     * Saldo por mês do período da subscrição, para a UI.
     *
     * @return array<int, array{month: string, label: string, quota: int, used: int, remaining: int, window_opens_on: CarbonImmutable, window_open: bool}>
     */
    public function remainingByMonth(Subscription $s): array
    {
        $s->loadMissing('plan');

        $first = CarbonImmutable::instance($s->start_date)->startOfMonth();
        $last = CarbonImmutable::instance($s->end_date ?? $s->start_date)->startOfMonth();

        // Uma só consulta para as contagens de todos os meses.
        $used = Appointment::query()
            ->where('subscription_id', $s->id)
            ->where('status', '!=', Status::Cancelled->value)
            ->get(['date'])
            ->countBy(fn (Appointment $a) => $a->date->format('Y-m'));

        $rows = [];
        for ($m = $first; $m->lte($last); $m = $m->addMonthNoOverflow()) {
            $quota = $this->quotaForMonth($s, $m);
            $u = (int) ($used[$m->format('Y-m')] ?? 0);
            $opens = $this->windowOpensOn($s, $m);

            $rows[] = [
                'month' => $m->format('Y-m'),
                'label' => self::monthLabel($m),
                'quota' => $quota,
                'used' => $u,
                'remaining' => max(0, $quota - $u),
                'window_opens_on' => $opens,
                'window_open' => $this->today()->gte($opens),
            ];
        }

        return $rows;
    }

    /**
     * Corre $callback e traduz erros da BD (trigger e restrições) em erros
     * de validação. Usado também pelos controllers ao editar/confirmar
     * marcações cobertas.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     *
     * @throws ValidationException
     */
    public function guard(callable $callback, string $field = 'date')
    {
        try {
            // Transação (ou savepoint, se já houver uma): no PostgreSQL um erro
            // aborta a transação em curso, e assim só se desfaz este passo.
            return DB::transaction(fn () => $callback());
        } catch (QueryException $e) {
            $code = $this->sqlState($e);

            if ($code !== null && isset(self::DB_ERRORS[$code])) {
                throw ValidationException::withMessages([$field => __(self::DB_ERRORS[$code])]);
            }

            throw $e;
        }
    }

    public static function monthLabel(CarbonInterface $m): string
    {
        $month = CarbonImmutable::instance($m)->locale(app()->getLocale());

        return app()->getLocale() === 'pt'
            ? $month->translatedFormat('F \\d\\e Y')
            : $month->translatedFormat('F Y');
    }

    // ------------------------------------------------------------------
    // Auxiliares
    // ------------------------------------------------------------------

    private function createAppointment(
        Subscription $s,
        User $barber,
        Service $service,
        CarbonImmutable $date,
        string $time,
        bool $bulk
    ): Appointment {
        $appointment = new Appointment([
            'date' => $date->toDateString(),
            'time' => $time,
            'status' => Status::Pending->value,
            'customer_id' => $s->user_id,
            'service_id' => $service->id,
            'barber_id' => $barber->id,
        ]);

        // Fora do $fillable de propósito: só este serviço os define.
        $appointment->forceFill([
            'subscription_id' => $s->id,
            'booked_in_bulk' => $bulk,
        ])->save();

        return $appointment;
    }

    private function ensureActive(Subscription $s, string $field = 'date'): void
    {
        if (! $s->isActive()) {
            $this->fail($field, 'A sua subscrição não está ativa.');
        }
    }

    private function ensureInPeriod(Subscription $s, CarbonImmutable $date, string $field, ?int $line = null): void
    {
        $start = CarbonImmutable::instance($s->start_date)->startOfDay();
        $end = $s->end_date ? CarbonImmutable::instance($s->end_date)->startOfDay() : null;

        if ($date->lt($start) || ($end !== null && $date->gt($end))) {
            $this->fail($field, __('A data tem de estar entre :start e :end (período da subscrição).', [
                'start' => $start->format('d/m/Y'),
                'end' => $end?->format('d/m/Y') ?? '—',
            ]));
        }
    }

    /**
     * @return array{0: User, 1: Service}
     */
    private function resolveBarberAndService(array $data, string $key = '', ?int $line = null): array
    {
        $prefix = $key === '' ? '' : "$key.";

        $barber = User::find($data['barber_id'] ?? null);
        if ($barber === null || ! $barber->isBarber() || ! $barber->active) {
            $this->fail($prefix.'barber_id', $this->prefix($line).'o barbeiro escolhido não é válido.');
        }

        $service = Service::find($data['service_id'] ?? null);
        if ($service === null) {
            $this->fail($prefix.'service_id', $this->prefix($line).'o serviço escolhido não é válido.');
        }

        return [$barber, $service];
    }

    private function ensureAvailable(User $barber, Service $service, CarbonImmutable $date, string $time, string $field, ?int $line = null): void
    {
        if (! $barber->isAvailableFor($service, $date->toDateString(), $time)) {
            $this->fail($field, $this->prefix($line).'o barbeiro não está disponível neste horário para este serviço.');
        }
    }

    private function windowMessage(Subscription $s, CarbonImmutable $date): string
    {
        return __('A marcação para :month só abre a :date.', [
            'month' => self::monthLabel($date),
            'date' => $this->windowOpensOn($s, $date)->format('d/m/Y'),
        ]);
    }

    private function quotaMessage(Subscription $s, CarbonImmutable $date): string
    {
        $quota = $this->quotaForMonth($s, $date);

        return __('Já usou as :quota marcações de :month incluídas na subscrição.', [
            'quota' => $quota,
            'month' => self::monthLabel($date),
        ]);
    }

    private function prefix(?int $line): string
    {
        return $line === null ? '' : __('Linha :number: ', ['number' => $line + 1]);
    }

    private function minutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return $h * 60 + $m;
    }

    private function sqlState(QueryException $e): ?string
    {
        $info = $e->errorInfo ?? null;

        if (is_array($info) && isset($info[0]) && is_string($info[0])) {
            return $info[0];
        }

        $code = (string) $e->getCode();

        return $code !== '' ? $code : null;
    }

    /**
     * Lança o erro de validação da marcação em bloco.
     *
     * As mensagens deste serviço são escritas em português diretamente no
     * código (concatenadas com nomes de meses, números de linha, etc.), por
     * isso não há uma chave de tradução fixa para passar a __(). Em inglês,
     * em vez disso, troca-se cada frase conhecida do ficheiro lang/en/*.php
     * que apareça dentro da mensagem pela sua tradução (da mais longa para a
     * mais curta, para não trocar só um pedaço de uma frase maior). É uma
     * solução prática para este caso, não a forma normal de traduzir no
     * resto da aplicação (que usa sempre chaves fixas com __('chave')).
     *
     * @return never
     *
     * @throws ValidationException
     */
    private function fail(string $field, string $message): void
    {
        $message = ucfirst($message);

        if (app()->getLocale() === 'en') {
            $translations = app('translator')->getLoader()->load('en', '*', '*');
            uksort($translations, fn (string $first, string $second): int => strlen($second) <=> strlen($first));

            foreach ($translations as $source => $translation) {
                if (str_contains($source, ' ') && stripos($message, $source) !== false) {
                    $message = str_ireplace($source, $translation, $message);
                }
            }
        }

        throw ValidationException::withMessages([$field => __($message)]);
    }
}
