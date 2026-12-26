<?php

namespace App\Http\Controllers;

use App\Enums\Status;
use App\Jobs\SyncAppointmentToGoogleCalendar;
use App\Models\User;
use App\Services\GoogleCalendarService;
use GuzzleHttp\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Throwable;

/**
 * Liga/desliga a conta Google Calendar do barbeiro (OAuth2 via Socialite)
 * e relança a sincronização das marcações quando liga ou quando há
 * sincronizações com erro.
 */
class GoogleCalendarController extends Controller
{
    private const CALENDAR_SCOPE = 'https://www.googleapis.com/auth/calendar.events.owned';

    // Início do fluxo OAuth: pede sempre consentimento offline, para
    // garantirmos sempre um refresh token (necessário para falar com a
    // API sem o barbeiro estar a navegar).
    public function connect(): RedirectResponse
    {
        return $this->provider()
            ->with([
                'access_type' => 'offline',
                'prompt' => 'consent',
            ])
            ->redirect();
    }

    // Volta da Google com o utilizador autorizado: liga a conta a este
    // barbeiro e relança a sincronização das marcações confirmadas futuras.
    public function callback(Request $request): RedirectResponse
    {
        $barber = $request->user();

        try {
            $googleAccount = $this->provider()->user();
        } catch (Throwable $exception) {
            Log::warning('Google Calendar connection was not completed.', [
                'barber_id' => $barber->id,
                'exception' => $exception::class,
            ]);

            return $this->availabilityRedirect()->withErrors([
                'google_calendar' => __('Nao foi possivel ligar a conta Google. Tenta novamente.'),
            ]);
        }

        $alreadyConnected = User::query()
            ->where('google_calendar_google_id', $googleAccount->getId())
            ->whereKeyNot($barber->id)
            ->exists();

        if ($alreadyConnected) {
            return $this->availabilityRedirect()->withErrors([
                'google_calendar' => __('Esta conta Google ja esta ligada a outro barbeiro.'),
            ]);
        }

        $refreshToken = $googleAccount->refreshToken;

        if (! $refreshToken && $barber->google_calendar_google_id !== $googleAccount->getId()) {
            return $this->availabilityRedirect()->withErrors([
                'google_calendar' => __('O Google nao devolveu permissao offline. Volta a tentar a ligacao.'),
            ]);
        }

        $barber->forceFill([
            'google_calendar_google_id' => $googleAccount->getId(),
            'google_calendar_email' => $googleAccount->getEmail(),
            'google_calendar_refresh_token' => $refreshToken ?? $barber->google_calendar_refresh_token,
            'google_calendar_access_token' => $googleAccount->token,
            'google_calendar_token_expires_at' => now()->addSeconds((int) ($googleAccount->expiresIn ?? 3600)),
        ])->save();

        $barber->appointmentsAsBarber()
            ->where('status', Status::Confirmed->value)
            ->whereDate('date', '>=', now('Europe/Lisbon')->toDateString())
            ->chunkById(100, function ($appointments): void {
                foreach ($appointments as $appointment) {
                    SyncAppointmentToGoogleCalendar::dispatch($appointment->id)->afterCommit();
                }
            });

        return $this->availabilityRedirect()->with('success', __('Google Calendar ligado. As marcacoes confirmadas serao sincronizadas.'));
    }

    // Desliga a conta Google deste barbeiro. Os eventos já criados ficam
    // no calendário do barbeiro; só paramos de os sincronizar.
    public function disconnect(Request $request, GoogleCalendarService $calendar): RedirectResponse
    {
        $barber = $request->user();
        $revocationFailed = false;

        try {
            $calendar->revokeAccess($barber);
        } catch (Throwable $exception) {
            $revocationFailed = true;

            Log::warning('Google Calendar access revocation failed during disconnect.', [
                'barber_id' => $barber->id,
                'exception' => $exception::class,
            ]);
        }

        $barber->forceFill([
            'google_calendar_google_id' => null,
            'google_calendar_email' => null,
            'google_calendar_refresh_token' => null,
            'google_calendar_access_token' => null,
            'google_calendar_token_expires_at' => null,
        ])->save();

        $response = $this->availabilityRedirect()->with(
            'success',
            __('Google Calendar desligado. Os eventos ja criados continuam no calendario Google.')
        );

        if ($revocationFailed) {
            $response->with('warning', __('Nao foi possivel revogar o acesso junto da Google. Remove a aplicacao nas definicoes da tua conta Google.'));
        }

        return $response;
    }

    // Volta a colocar na fila as marcações cuja última sincronização falhou.
    public function retryFailed(Request $request): RedirectResponse
    {
        $barber = $request->user();

        if (! $barber->hasGoogleCalendarConnection()) {
            return $this->availabilityRedirect()->withErrors([
                'google_calendar' => __('Liga primeiro uma conta Google Calendar.'),
            ]);
        }

        $barber->appointmentsAsBarber()
            ->whereNotNull('google_calendar_sync_error')
            ->chunkById(100, function ($appointments): void {
                foreach ($appointments as $appointment) {
                    SyncAppointmentToGoogleCalendar::dispatch($appointment->id)->afterCommit();
                }
            });

        return $this->availabilityRedirect()->with('success', __('As sincronizacoes com erro foram colocadas novamente na fila.'));
    }

    private function provider(): GoogleProvider
    {
        $provider = Socialite::driver('google')
            ->redirectUrl($this->callbackUrl())
            ->scopes([self::CALENDAR_SCOPE]);

        if (filled(config('services.google.ca_bundle'))) {
            $provider->setHttpClient(new Client([
                'verify' => config('services.google.ca_bundle'),
            ]));
        }

        return $provider;
    }

    private function callbackUrl(): string
    {
        return config('services.google.calendar_redirect') ?: route('barber.google-calendar.callback');
    }

    private function availabilityRedirect(): RedirectResponse
    {
        return redirect()->route('barber.availability');
    }
}
