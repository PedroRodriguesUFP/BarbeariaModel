<?php

namespace App\Jobs;

use App\Enums\Status;
use App\Models\Appointment;
use App\Models\User;
use App\Services\GoogleCalendarService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mantém o Google Calendar do barbeiro alinhado com uma marcação.
 *
 * Corre em fila (não no pedido do utilizador): cria/atualiza o evento
 * quando a marcação fica confirmada ou concluída, apaga-o quando é
 * cancelada, pendente ou removida, e move o evento se a marcação mudar
 * de barbeiro. `wasDeleted`/`deletedCalendarUserId`/`deletedEventId`
 * guardam o que era preciso para apagar o evento quando a própria
 * marcação já não existe na base de dados.
 */
class SyncAppointmentToGoogleCalendar implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(
        public int $appointmentId,
        public bool $wasDeleted = false,
        public ?int $deletedCalendarUserId = null,
        public ?string $deletedEventId = null
    ) {}

    public function backoff(): array
    {
        return [10, 30, 120, 300];
    }

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('google-calendar-appointment-'.$this->appointmentId))
                ->releaseAfter(15)
                ->expireAfter(180),
        ];
    }

    public function handle(GoogleCalendarService $calendar): void
    {
        $appointment = Appointment::with(['barber', 'service', 'customer'])->find($this->appointmentId);

        if ($appointment === null) {
            if ($this->wasDeleted) {
                $this->deleteDeletedEvent($calendar);
            }

            return;
        }

        if ($appointment->status === Status::Cancelled || $appointment->status === Status::Pending) {
            $this->deleteMappedEvent($appointment, $calendar);

            return;
        }

        if (! in_array($appointment->status, [Status::Confirmed, Status::Completed], true)) {
            return;
        }

        if (
            $appointment->google_calendar_event_id !== null
            && $appointment->google_calendar_user_id !== null
            && (int) $appointment->google_calendar_user_id !== (int) $appointment->barber_id
        ) {
            $previousBarber = User::find($appointment->google_calendar_user_id);

            if ($previousBarber !== null) {
                $calendar->deleteAppointmentEvent($previousBarber, $appointment->google_calendar_event_id);
            }

            $appointment->forceFill([
                'google_calendar_event_id' => null,
                'google_calendar_user_id' => null,
                'google_calendar_synced_at' => null,
            ])->saveQuietly();

            $appointment->refresh();
        }

        if (! $appointment->barber->hasGoogleCalendarConnection()) {
            return;
        }

        $eventId = $calendar->upsertAppointmentEvent($appointment, $appointment->barber);
        $latestAppointment = Appointment::find($appointment->id);

        if (
            $latestAppointment === null
            || $latestAppointment->status === Status::Cancelled
            || (int) $latestAppointment->barber_id !== (int) $appointment->barber_id
        ) {
            $calendar->deleteAppointmentEvent($appointment->barber, $eventId);

            return;
        }

        $latestAppointment->forceFill([
            'google_calendar_event_id' => $eventId,
            'google_calendar_user_id' => $appointment->barber_id,
            'google_calendar_synced_at' => now(),
            'google_calendar_sync_error' => null,
        ])->saveQuietly();
    }

    public function failed(?Throwable $exception): void
    {
        $appointment = Appointment::find($this->appointmentId);

        if ($appointment !== null) {
            $appointment->forceFill([
                'google_calendar_sync_error' => 'A sincronizacao falhou. Liga novamente a conta Google ou tenta sincronizar outra vez.',
            ])->saveQuietly();
        }

        Log::error('Google Calendar appointment synchronization exhausted retries.', [
            'appointment_id' => $this->appointmentId,
            'barber_id' => $appointment?->barber_id ?? $this->deletedCalendarUserId,
            'exception' => $exception === null ? null : $exception::class,
        ]);
    }

    private function deleteMappedEvent(Appointment $appointment, GoogleCalendarService $calendar): void
    {
        if ($appointment->google_calendar_event_id !== null) {
            $barber = User::find($appointment->google_calendar_user_id ?? $appointment->barber_id);

            if ($barber !== null) {
                $calendar->deleteAppointmentEvent($barber, $appointment->google_calendar_event_id);
            }
        }

        $appointment->forceFill([
            'google_calendar_event_id' => null,
            'google_calendar_user_id' => null,
            'google_calendar_synced_at' => null,
            'google_calendar_sync_error' => null,
        ])->saveQuietly();
    }

    private function deleteDeletedEvent(GoogleCalendarService $calendar): void
    {
        if ($this->deletedCalendarUserId === null || $this->deletedEventId === null) {
            return;
        }

        $barber = User::find($this->deletedCalendarUserId);

        if ($barber !== null) {
            $calendar->deleteAppointmentEvent($barber, $this->deletedEventId);
        }
    }
}
