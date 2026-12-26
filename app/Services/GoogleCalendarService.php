<?php

namespace App\Services;

use App\Exceptions\GoogleCalendarApiException;
use App\Models\Appointment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Fala com a API do Google Calendar em nome de um barbeiro (OAuth2 com
 * refresh token guardado por utilizador). Cria/atualiza/apaga o evento de
 * uma marcação e verifica conflitos com eventos que já existam no
 * calendário do barbeiro (fora da aplicação).
 *
 * Qualquer falha de rede ou de resposta da API vira GoogleCalendarApiException
 * (ou ValidationException nas duas verificações de disponibilidade), nunca
 * um erro 500 não tratado.
 */
class GoogleCalendarService
{
    private const API_URL = 'https://www.googleapis.com/calendar/v3';

    private const TIME_ZONE = 'Europe/Lisbon';

    // O barbeiro tem algum evento no Google Calendar que ocupe este intervalo?
    // Usado ao validar uma nova marcação (ver User::isAvailableFor).
    public function hasBusyConflict(User $barber, Carbon $start, Carbon $end): bool
    {
        if (! $barber->hasGoogleCalendarConnection()) {
            return false;
        }

        try {
            foreach ($this->eventsBetween($barber, $start, $end) as $event) {
                $eventStart = $this->eventDateTime($event['start'] ?? []);
                $eventEnd = $this->eventDateTime($event['end'] ?? []);

                if ($eventStart !== null && $eventEnd !== null && $start->lt($eventEnd) && $end->gt($eventStart)) {
                    return true;
                }
            }

            return false;
        } catch (Throwable $exception) {
            Log::warning('Google Calendar availability check failed.', [
                'barber_id' => $barber->id,
                'exception' => $exception::class,
            ]);

            throw ValidationException::withMessages([
                'time' => 'Nao foi possivel verificar o Google Calendar do barbeiro. Tenta novamente dentro de instantes.',
            ]);
        }
    }

    /** @return array<string, list<array{time: string, end_time: string, all_day: bool}>> */
    // Mesma verificação que hasBusyConflict(), mas devolve os intervalos
    // ocupados dia a dia, para mostrar na agenda em vez de só bloquear.
    public function busyEventsForCalendar(User $barber, Carbon $start, Carbon $end): array
    {
        if (! $barber->hasGoogleCalendarConnection()) {
            return [];
        }

        try {
            $busyEvents = [];

            foreach ($this->eventsBetween($barber, $start, $end) as $event) {
                $eventStart = $this->eventDateTime($event['start'] ?? []);
                $eventEnd = $this->eventDateTime($event['end'] ?? []);

                if ($eventStart === null || $eventEnd === null || ! $start->lt($eventEnd) || ! $end->gt($eventStart)) {
                    continue;
                }

                $isAllDay = isset($event['start']['date']);
                $eventStart = $eventStart->copy()->setTimezone(self::TIME_ZONE);
                $eventEnd = $eventEnd->copy()->setTimezone(self::TIME_ZONE);
                $day = $eventStart->copy()->startOfDay();

                while ($day->lt($eventEnd)) {
                    $dayEnd = $day->copy()->endOfDay();
                    $busyEvents[$day->toDateString()][] = [
                        'time' => $isAllDay
                            ? 'Dia inteiro'
                            : ($eventStart->gt($day) ? $eventStart->format('H:i') : '00:00'),
                        'end_time' => $isAllDay
                            ? ''
                            : ($eventEnd->lt($dayEnd) ? $eventEnd->format('H:i') : '24:00'),
                        'all_day' => $isAllDay,
                    ];
                    $day->addDay()->startOfDay();
                }
            }

            return $busyEvents;
        } catch (Throwable $exception) {
            Log::warning('Google Calendar display sync failed.', [
                'barber_id' => $barber->id,
                'exception' => $exception::class,
            ]);

            throw ValidationException::withMessages([
                'time' => 'Nao foi possivel carregar os eventos do Google Calendar. Tenta novamente dentro de instantes.',
            ]);
        }
    }

    // Cria o evento da marcação no calendário do barbeiro, ou atualiza-o
    // se já existir (o id do evento é sempre o mesmo, gerado por eventIdFor).
    public function upsertAppointmentEvent(Appointment $appointment, User $barber): string
    {
        $appointment->loadMissing(['customer', 'service']);

        if (! $appointment->time || ! $appointment->service) {
            throw new GoogleCalendarApiException('The appointment is missing a time or service.');
        }

        $start = Carbon::parse(
            $appointment->date->toDateString().' '.$appointment->time,
            self::TIME_ZONE
        );
        $end = $start->copy()->addMinutes($appointment->service->duration_minutes);
        $eventId = $appointment->google_calendar_event_id
            ?? self::eventIdFor($appointment->id, $barber->id);

        $payload = [
            'id' => $eventId,
            'summary' => $appointment->service->name.' - '.$appointment->customerDisplayName(),
            'visibility' => 'private',
            'start' => [
                'dateTime' => $start->toRfc3339String(),
                'timeZone' => self::TIME_ZONE,
            ],
            'end' => [
                'dateTime' => $end->toRfc3339String(),
                'timeZone' => self::TIME_ZONE,
            ],
            'extendedProperties' => [
                'private' => [
                    'barbershopAppointmentId' => (string) $appointment->id,
                ],
            ],
        ];

        if ($appointment->google_calendar_event_id !== null) {
            $response = $this->calendarRequest(
                $barber,
                'PUT',
                '/calendars/primary/events/'.$eventId,
                payload: $payload,
                acceptedStatuses: [404]
            );

            if ($response->status() !== 404) {
                return $response->json('id') ?? $eventId;
            }
        }

        $response = $this->calendarRequest(
            $barber,
            'POST',
            '/calendars/primary/events',
            payload: $payload,
            acceptedStatuses: [409]
        );

        if ($response->status() === 409) {
            $response = $this->calendarRequest(
                $barber,
                'PUT',
                '/calendars/primary/events/'.$eventId,
                payload: $payload
            );
        }

        return $response->json('id') ?? $eventId;
    }

    // Remove o evento da marcação do calendário do barbeiro, se existir.
    public function deleteAppointmentEvent(User $barber, string $eventId): void
    {
        if (! $barber->hasGoogleCalendarConnection()) {
            return;
        }

        $this->calendarRequest(
            $barber,
            'DELETE',
            '/calendars/primary/events/'.$eventId,
            acceptedStatuses: [404]
        );
    }

    // Revoga o refresh token junto da Google (ao desligar a conta Google Calendar).
    public function revokeAccess(User $barber): void
    {
        $refreshToken = $barber->google_calendar_refresh_token;

        if (! $refreshToken) {
            return;
        }

        try {
            $response = Http::asForm()
                ->withOptions(['verify' => config('services.google.ca_bundle') ?: true])
                ->timeout(10)
                ->post('https://oauth2.googleapis.com/revoke', ['token' => $refreshToken]);

            if ($response->serverError()) {
                $response->throw();
            }
        } catch (Throwable $exception) {
            throw new GoogleCalendarApiException('Google Calendar access could not be revoked.', $exception);
        }
    }

    private function calendarRequest(
        User $barber,
        string $method,
        string $path,
        array $query = [],
        ?array $payload = null,
        array $acceptedStatuses = []
    ): Response {
        try {
            $response = $this->sendCalendarRequest($barber, $method, $path, $query, $payload);

            if ($response->status() === 401) {
                $barber->forceFill([
                    'google_calendar_access_token' => null,
                    'google_calendar_token_expires_at' => null,
                ])->saveQuietly();

                $response = $this->sendCalendarRequest($barber, $method, $path, $query, $payload);
            }

            if (! $response->successful() && ! in_array($response->status(), $acceptedStatuses, true)) {
                $response->throw();
            }

            return $response;
        } catch (Throwable $exception) {
            throw new GoogleCalendarApiException('Google Calendar request failed.', $exception);
        }
    }

    private function sendCalendarRequest(
        User $barber,
        string $method,
        string $path,
        array $query,
        ?array $payload
    ): Response {
        $options = [];

        if ($query !== []) {
            $options['query'] = $query;
        }

        if ($payload !== null) {
            $options['json'] = $payload;
        }

        return Http::withToken($this->accessToken($barber))
            ->withOptions(['verify' => config('services.google.ca_bundle') ?: true])
            ->acceptJson()
            ->timeout(10)
            ->send($method, self::API_URL.$path, $options);
    }

    private function accessToken(User $barber): string
    {
        if (
            $barber->google_calendar_access_token
            && $barber->google_calendar_token_expires_at?->isAfter(now()->addMinute())
        ) {
            return $barber->google_calendar_access_token;
        }

        $clientId = config('services.google.client_id');
        $clientSecret = config('services.google.client_secret');
        $refreshToken = $barber->google_calendar_refresh_token;

        if (! $clientId || ! $clientSecret || ! $refreshToken) {
            throw new GoogleCalendarApiException('Google Calendar credentials are not configured.');
        }

        try {
            $response = Http::asForm()
                ->withOptions(['verify' => config('services.google.ca_bundle') ?: true])
                ->timeout(10)
                ->post('https://oauth2.googleapis.com/token', [
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $refreshToken,
                ])
                ->throw();

            $token = $response->json('access_token');

            if (! is_string($token) || $token === '') {
                throw new GoogleCalendarApiException('Google OAuth returned an invalid access token.');
            }

            $barber->forceFill([
                'google_calendar_access_token' => $token,
                'google_calendar_token_expires_at' => now()->addSeconds((int) $response->json('expires_in', 3600)),
                'google_calendar_refresh_token' => $response->json('refresh_token') ?? $refreshToken,
            ])->saveQuietly();

            return $token;
        } catch (Throwable $exception) {
            throw new GoogleCalendarApiException('Google OAuth token refresh failed.', $exception);
        }
    }

    /** @return list<array<string, mixed>> */
    private function eventsBetween(User $barber, Carbon $start, Carbon $end): array
    {
        $events = [];
        $pageToken = null;

        do {
            $query = [
                'timeMin' => $start->copy()->setTimezone(self::TIME_ZONE)->toRfc3339String(),
                'timeMax' => $end->copy()->setTimezone(self::TIME_ZONE)->toRfc3339String(),
                'singleEvents' => 'true',
                'orderBy' => 'startTime',
                'showDeleted' => 'false',
                'maxResults' => 2500,
            ];

            if ($pageToken !== null) {
                $query['pageToken'] = $pageToken;
            }

            $page = $this->calendarRequest($barber, 'GET', '/calendars/primary/events', $query)->json();

            if (! is_array($page)) {
                throw new GoogleCalendarApiException('Google Calendar returned an invalid events response.');
            }

            foreach ($page['items'] ?? [] as $event) {
                if (is_array($event) && ! $this->isManagedEvent($event) && ! $this->isTransparentOrCancelled($event)) {
                    $events[] = $event;
                }
            }

            $pageToken = $page['nextPageToken'] ?? null;
        } while ($pageToken !== null);

        return $events;
    }

    public static function eventIdFor(int $appointmentId, int $barberId): string
    {
        return substr(hash('sha256', "barbershop:appointment:{$appointmentId}:barber:{$barberId}"), 0, 40);
    }

    /** @param array<string, mixed> $event */
    private function isManagedEvent(array $event): bool
    {
        return isset($event['extendedProperties']['private']['barbershopAppointmentId']);
    }

    /** @param array<string, mixed> $event */
    private function isTransparentOrCancelled(array $event): bool
    {
        return ($event['status'] ?? null) === 'cancelled'
            || ($event['transparency'] ?? null) === 'transparent';
    }

    /** @param array<string, mixed> $dateTime */
    private function eventDateTime(array $dateTime): ?Carbon
    {
        $value = $dateTime['dateTime'] ?? $dateTime['date'] ?? null;

        return is_string($value) ? Carbon::parse($value, self::TIME_ZONE) : null;
    }
}
