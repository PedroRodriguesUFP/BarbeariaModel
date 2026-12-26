<?php

namespace App\Observers;

use App\Enums\Status;
use App\Jobs\SyncAppointmentToGoogleCalendar;
use App\Models\Appointment;
use App\Services\GoogleCalendarService;

/**
 * Dispara a sincronização com o Google Calendar (SyncAppointmentToGoogleCalendar)
 * sempre que uma marcação muda de um jeito que afeta o calendário do
 * barbeiro: criada já confirmada, confirmada/cancelada, apagada ou
 * restaurada. O trabalho pesado fica todo no Job; o observer só decide
 * quando vale a pena acioná-lo.
 */
class AppointmentObserver
{
    /**
     * Handle the Appointment "created" event.
     */
    public function created(Appointment $appointment): void
    {
        if ($appointment->status === Status::Confirmed) {
            SyncAppointmentToGoogleCalendar::dispatch($appointment->id)->afterCommit();
        }
    }

    /**
     * Handle the Appointment "updated" event.
     */
    public function updated(Appointment $appointment): void
    {
        $relevantFieldsChanged = $appointment->wasChanged([
            'date',
            'time',
            'service_id',
            'barber_id',
            'status',
        ]);

        if (! $relevantFieldsChanged) {
            return;
        }

        if (
            $appointment->status === Status::Confirmed
            || ($appointment->status === Status::Cancelled && $appointment->google_calendar_event_id !== null)
        ) {
            SyncAppointmentToGoogleCalendar::dispatch($appointment->id)->afterCommit();
        }
    }

    /**
     * Handle the Appointment "deleted" event.
     */
    public function deleted(Appointment $appointment): void
    {
        if ($appointment->google_calendar_event_id === null && $appointment->status !== Status::Confirmed) {
            return;
        }

        $calendarUserId = $appointment->google_calendar_user_id ?? $appointment->barber_id;
        $eventId = $appointment->google_calendar_event_id
            ?? GoogleCalendarService::eventIdFor($appointment->id, $calendarUserId);

        SyncAppointmentToGoogleCalendar::dispatch(
            $appointment->id,
            true,
            $calendarUserId,
            $eventId
        )->afterCommit();
    }

    /**
     * Handle the Appointment "restored" event.
     */
    public function restored(Appointment $appointment): void
    {
        if ($appointment->google_calendar_event_id !== null) {
            SyncAppointmentToGoogleCalendar::dispatch($appointment->id)->afterCommit();
        }
    }

    /**
     * Handle the Appointment "force deleted" event.
     */
    public function forceDeleted(Appointment $appointment): void
    {
        $this->deleted($appointment);
    }
}
