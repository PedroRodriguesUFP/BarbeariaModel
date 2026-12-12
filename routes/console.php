<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('send-mail {recipient=guilhermetaipa12@gmail.com : Destinatário do e-mail}', function () {
    $to = $this->argument('recipient');
    $mailer = config('mail.default');
    $host = config('mail.mailers.smtp.host');
    $port = config('mail.mailers.smtp.port');
    $username = config('mail.mailers.smtp.username');

    $this->info("=== Diagnóstico de Envio SMTP ===");
    $this->line("Mailer ativo: <comment>{$mailer}</comment>");
    $this->line("Host SMTP: <comment>{$host}:{$port}</comment>");
    $this->line("Utilizador SMTP: <comment>" . ($username ?: '(não configurado)') . "</comment>");
    $this->line("Destinatário: <comment>{$to}</comment>");
    $this->line("---------------------------------");

    if ($mailer === 'smtp' && empty($username)) {
        $this->warn("Atenção: MAIL_USERNAME está vazio no ficheiro .env!");
        $this->warn("A maioria dos servidores SMTP (como Gmail) exige credenciais para enviar para endereços reais.");
    }

    $this->info("A enviar e-mail via SMTP...");

    try {
        Mail::raw(
            "Olá!\n\nEste é um e-mail de teste enviado com sucesso a partir da aplicação BarbeariaModel via SMTP.\n\nData e hora: " . now()->format('d/m/Y H:i:s') . "\nServidor: {$host}",
            function ($message) use ($to) {
                $message->to($to)
                    ->subject('Teste de Envio SMTP - BarbeariaModel');
            }
        );

        $this->info("✅ E-mail enviado com sucesso para {$to}!");
        return 0;
    } catch (\Throwable $e) {
        $this->error("❌ Falha no envio do e-mail:");
        $this->line($e->getMessage());
        return 1;
    }
})->purpose('Enviar e-mail de teste via SMTP');

Artisan::command('test-verification-mail {email=guilhermetaipa12@gmail.com : Email do utilizador registado}', function () {
    $email = $this->argument('email');
    $user = \App\Models\User::where('email', $email)->first();

    if (! $user) {
        $this->error("Utilizador com email {$email} não encontrado na base de dados!");
        return 1;
    }

    $this->info("A simular o envio do e-mail oficial de verificação do site para {$email}...");

    try {
        $user->sendEmailVerificationNotification();
        $this->info("✅ E-mail oficial de verificação da Barbearia enviado com sucesso para {$email}!");
        return 0;
    } catch (\Throwable $e) {
        $this->error("❌ Erro ao enviar notificação de verificação: " . $e->getMessage());
        return 1;
    }
})->purpose('Testar o e-mail oficial de verificação do site');

// ---------------- Subscrições (F8) ----------------
// Precisa de "php artisan schedule:run" no cron do servidor (ver README).
\Illuminate\Support\Facades\Schedule::command('subscriptions:expire')->dailyAt('00:10');
\Illuminate\Support\Facades\Schedule::command('subscriptions:notify-window')->dailyAt('09:00');
