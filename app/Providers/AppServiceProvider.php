<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Listeners\RegistarEventosDeAutenticacao;
use App\Models\Appointment;
use App\Models\User;
use App\Observers\AppointmentObserver;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Só força HTTPS quando o endereço público configurado é HTTPS.
        if (str_starts_with(config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
        Appointment::observe(AppointmentObserver::class);

        // Fora de produção, aceder a uma relação que não foi carregada com with()
        // lança uma exceção. É assim que se descobrem os N+1.
        Model::preventLazyLoading(! $this->app->isProduction());

        // Botões de página com o estilo do site (em vez do desenho Tailwind por defeito).
        Paginator::defaultView('vendor.pagination.barbearia');

        // O admin passa em todas as verificações, de todas as policies.
        // Por isso as policies não repetem esta regra.
        Gate::before(function (User $user, string $ability) {
            if ($user->role === UserRole::Admin) {
                return true; // NOSONAR - admin tem acesso total; null delega nas policies
            }

            return null;
        });

        Gate::define('viewBarberCalendar', function (User $user, User $barber) {
            return $user->id === $barber->id;
        });

        // Regista logins, falhas, bloqueios e logouts (ver o ficheiro do listener).
        Event::subscribe(RegistarEventosDeAutenticacao::class);

        // Personaliza o email de verificação para incluir o código OTP de 6 dígitos
        VerifyEmail::toMailUsing(function (User $notifiable, string $url) {
            $code = cache()->get($notifiable->verificationCodeCacheKey())
                ?? $notifiable->generateEmailVerificationCode();

            return (new MailMessage)
                ->subject(__('Código de Verificação: :code - Barbearia', ['code' => $code]))
                ->greeting(__('Olá, :name!', ['name' => $notifiable->name]))
                ->line(__('Usa o seguinte código de 6 dígitos para confirmar a tua conta na Barbearia:'))
                ->line("# {$code}")
                ->line(__('Este código expira em 15 minutos.'))
                ->action('Ou confirma diretamente com este link', $url)
                ->line(__('Se não foste tu a criar conta na Barbearia, podes ignorar esta mensagem com segurança.'));
        });
    }
}
