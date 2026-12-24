<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;
use UnexpectedValueException;

class HolidayService
{
    /**
     * Check whether a date is a public holiday in Portugal.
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
     * Get Portugal's public holidays for a year, cached for 30 days.
     *
     * If the external service falls over (timeout, erro, resposta inválida),
     * não deixamos isso rebentar o pedido de marcação com um 500 (R5). Em vez
     * disso usamos o último resultado conhecido, mesmo que já tenha expirado
     * da cache normal, e só na pior hipótese (primeiro pedido de sempre para
     * aquele ano, serviço em baixo) assumimos "sem feriados conhecidos".
     *
     * @return array<int, array<string, mixed>>
     */
    public function getHolidays(int $year): array
    {
        $cacheKey = "holidays_PT_{$year}";
        $staleKey = "{$cacheKey}_stale";

        try {
            $holidays = Cache::remember($cacheKey, now()->addDays(30), fn () => $this->fetchHolidays($year));

            // Guardada sem expirar, só para servir de rede de segurança.
            Cache::forever($staleKey, $holidays);

            return $holidays;
        } catch (Throwable $e) {
            Log::warning('HolidayService: falha ao consultar o serviço externo de feriados.', [
                'year' => $year,
                'erro' => $e->getMessage(),
            ]);

            return Cache::get($staleKey, []);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchHolidays(int $year): array
    {
        $response = Http::timeout(10)
            ->get("https://nagerholidays.com/api/v4/Holidays/PT/{$year}");

        $response->throw();

        $holidays = $response->json();

        if (! is_array($holidays)) {
            throw new UnexpectedValueException('The holiday API returned an invalid response.');
        }

        return $holidays;
    }
}
