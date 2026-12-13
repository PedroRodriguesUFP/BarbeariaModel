<?php

use App\Services\HolidayService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    Cache::flush();
    Http::preventStrayRequests();
});

test('reconhece um feriado devolvido pelo serviço externo', function () {
    Http::fake([
        'nagerholidays.com/*' => Http::response([['date' => '2027-12-25', 'name' => 'Christmas Day']], 200),
    ]);

    $service = app(HolidayService::class);

    expect($service->isPublicHoliday('2027-12-25'))->toBeTrue()
        ->and($service->isPublicHoliday('2027-12-26'))->toBeFalse();
});

test('guarda a resposta em cache e não volta a chamar o serviço', function () {
    Http::fake(['nagerholidays.com/*' => Http::response([['date' => '2027-01-01']], 200)]);

    $service = app(HolidayService::class);
    $service->isPublicHoliday('2027-01-01');
    $service->isPublicHoliday('2027-05-05');

    Http::assertSentCount(1);
});

test('se o serviço responde com erro 500, a marcação não rebenta: não há feriado e fica registo', function () {
    Log::spy();
    Http::fake(['nagerholidays.com/*' => Http::response('erro', 500)]);

    expect(app(HolidayService::class)->isPublicHoliday('2027-12-25'))->toBeFalse();

    Log::shouldHaveReceived('warning')->once();
});

test('se a ligação falha ou expira, a marcação não rebenta', function () {
    Log::spy();
    Http::fake(fn () => throw new ConnectionException('timeout'));

    expect(app(HolidayService::class)->isPublicHoliday('2027-12-25'))->toBeFalse();

    Log::shouldHaveReceived('warning')->once();
});

test('resposta inválida do serviço é tratada como falha', function () {
    Log::spy();
    Http::fake(['nagerholidays.com/*' => Http::response('isto não é uma lista', 200)]);

    expect(app(HolidayService::class)->isPublicHoliday('2027-12-25'))->toBeFalse();

    Log::shouldHaveReceived('warning')->once();
});

test('depois de uma falha o serviço não é chamado outra vez durante alguns minutos', function () {
    Log::spy();
    Http::fake(['nagerholidays.com/*' => Http::response('erro', 503)]);

    $service = app(HolidayService::class);
    $service->isPublicHoliday('2027-12-25');
    $sentAfterFirst = Http::recorded()->count();

    $service->isPublicHoliday('2027-12-26');

    expect(Http::recorded()->count())->toBe($sentAfterFirst);
});

test('uma falha não é guardada como se fossem os feriados do ano', function () {
    Log::spy();
    Http::fake(['nagerholidays.com/*' => Http::response('erro', 500)]);

    app(HolidayService::class)->getHolidays(2027);

    expect(Cache::has('holidays_PT_2027'))->toBeFalse();
});
