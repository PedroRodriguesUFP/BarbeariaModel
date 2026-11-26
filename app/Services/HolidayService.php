<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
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
     * @return array<int, array<string, mixed>>
     */
    public function getHolidays(int $year): array
    {
        return Cache::remember(
            "holidays_PT_{$year}",
            now()->addDays(30),
            function () use ($year) {
                $response = Http::timeout(10)
                    ->get("https://nagerholidays.com/api/v4/Holidays/PT/{$year}");

                $response->throw();

                $holidays = $response->json();

                if (! is_array($holidays)) {
                    throw new UnexpectedValueException('The holiday API returned an invalid response.');
                }

                return $holidays;
            }
        );
    }
}
