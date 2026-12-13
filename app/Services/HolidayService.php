<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;
use UnexpectedValueException;

/**
 * Feriados nacionais de Portugal, vindos de um serviço externo.
 *
 * Tratamento de falhas (R5):
 *  - tempos de espera curtos (ligação e resposta) e 2 novas tentativas;
 *  - qualquer falha (rede, HTTP 4xx/5xx, resposta inválida) é registada e NÃO
 *    rebenta a marcação: sem dados, assume-se que não há feriado;
 *  - depois de uma falha o serviço não é chamado outra vez durante alguns
 *    minutos, para uma API em baixo não atrasar cada pedido;
 *  - só respostas válidas ficam em cache (30 dias).
 */
class HolidayService
{
    private const CACHE_DAYS = 30;

    private const FAILURE_PAUSE_MINUTES = 5;

    /**
     * Get whether a date is a public holiday in Portugal.
     */
    public function isPublicHoliday(string $date): bool
    {
        $parsedDate = Carbon::parse($date);
        $normalizedDate = $parsedDate->toDateString();
        $year = (int) $parsedDate->year;

        foreach ($this->getHolidays($year) as $holiday) {
            if (! is_array($holiday)) {
                continue;
            }

            if (($holiday['date'] ?? null) === $normalizedDate) {
                return true;
            }
        }

        return false;
    }

    /**
     * Feriados de Portugal num ano. Devolve [] se o serviço externo falhar.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getHolidays(int $year): array
    {
        $cacheKey = "holidays_PT_{$year}";
        $failureKey = "{$cacheKey}_failed";

        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $cached;
        }

        // Serviço em baixo há pouco: não insistir já.
        if (Cache::has($failureKey)) {
            return [];
        }

        try {
            $holidays = $this->fetchHolidays($year);
        } catch (Throwable $e) {
            Cache::put($failureKey, true, now()->addMinutes(self::FAILURE_PAUSE_MINUTES));

            Log::warning('Serviço de feriados indisponível: a assumir que não há feriado.', [
                'year' => $year,
                'erro' => $e->getMessage(),
            ]);

            return [];
        }

        Cache::put($cacheKey, $holidays, now()->addDays(self::CACHE_DAYS));

        return $holidays;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchHolidays(int $year): array
    {
        $response = Http::connectTimeout(3)
            ->timeout(5)
            ->retry(2, 200, throw: false)
            ->get("https://nagerholidays.com/api/v4/Holidays/PT/{$year}");

        $response->throw();

        $holidays = $response->json();

        if (! is_array($holidays)) {
            throw new UnexpectedValueException('The holiday API returned an invalid response.');
        }

        return $holidays;
    }
}
