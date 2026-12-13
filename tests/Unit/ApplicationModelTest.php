<?php

use App\Enums\PaymentStatus;
use App\Enums\Status;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\Review;
use App\Models\ScheduleBlock;
use App\Models\Service;
use App\Models\User;
use App\Policies\ReviewPolicy;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

uses(TestCase::class);

test('payment status helpers and formatted amount cover every status', function () {
    $pending = new Payment(['status' => PaymentStatus::Pending->value, 'amount' => 12.5]);
    $paid = new Payment(['status' => PaymentStatus::Paid->value, 'amount' => 1234.5]);
    $failed = new Payment(['status' => PaymentStatus::Failed->value]);
    $refunded = new Payment(['status' => PaymentStatus::Refunded->value]);

    expect($pending->isPending())->toBeTrue()
        ->and($pending->isPaid())->toBeFalse()
        ->and($pending->canBeRefunded())->toBeFalse()
        ->and($paid->isPaid())->toBeTrue()
        ->and($paid->canBeRefunded())->toBeTrue()
        ->and($paid->getFormattedAmount())->toBe('1.234,50 €')
        ->and($failed->isFailed())->toBeTrue()
        ->and($refunded->isRefunded())->toBeTrue();
});

test('payment state changes persist and non paid payments cannot be refunded', function () {
    $paid = Mockery::mock(Payment::class)->makePartial();
    $paid->shouldReceive('save')->once()->andReturnTrue();
    $paid->status = PaymentStatus::Pending->value;
    $paid->markAsPaid();

    expect($paid->status)->toBe(PaymentStatus::Paid->value)
        ->and($paid->paid_at)->not->toBeNull();

    $failed = Mockery::mock(Payment::class)->makePartial();
    $failed->shouldReceive('save')->once()->andReturnTrue();
    $failed->markAsFailed();
    expect($failed->status)->toBe(PaymentStatus::Failed->value);

    $refunded = Mockery::mock(Payment::class)->makePartial();
    $refunded->shouldReceive('save')->once()->andReturnTrue();
    $refunded->status = PaymentStatus::Paid->value;
    $refunded->markAsRefunded();
    expect($refunded->status)->toBe(PaymentStatus::Refunded->value);

    expect(fn () => (new Payment(['status' => PaymentStatus::Pending->value]))->markAsRefunded())
        ->toThrow(LogicException::class);
});

test('review rating classification validation and updates cover boundaries', function () {
    $review = new Review(['rating' => 4]);
    expect($review->isPositive())->toBeTrue()
        ->and($review->isNegative())->toBeFalse();

    $review->rating = 2;
    expect($review->isPositive())->toBeFalse()
        ->and($review->isNegative())->toBeTrue();

    $review->rating = 3;
    expect($review->isPositive())->toBeFalse()
        ->and($review->isNegative())->toBeFalse();

    $review->reviewable_type = (new User)->getMorphClass();
    expect($review->isAboutBarber())->toBeTrue()
        ->and($review->isAboutService())->toBeFalse();

    $review->reviewable_type = (new Service)->getMorphClass();
    expect($review->isAboutService())->toBeTrue()
        ->and($review->isAboutBarber())->toBeFalse();

    $updatableReview = Mockery::mock(Review::class)->makePartial();
    $updatableReview->shouldReceive('save')->twice()->andReturnTrue();
    $updatableReview->updateRating(5);
    $updatableReview->updateComment('Bom serviço.');
    expect($updatableReview->rating)->toBe(5)
        ->and($updatableReview->comment)->toBe('Bom serviço.');

    expect(fn () => $updatableReview->updateRating(0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $updatableReview->updateRating(6))->toThrow(InvalidArgumentException::class);
});

test('appointment state helpers enforce valid transitions and walk-in display names', function () {
    $appointment = Mockery::mock(Appointment::class)->makePartial();
    $appointment->status = Status::Pending;
    $appointment->walk_in_name = 'Cliente sem conta';
    expect($appointment->isPending())->toBeTrue()
        ->and($appointment->canBeConfirmed())->toBeTrue()
        ->and($appointment->canBeCompleted())->toBeFalse()
        ->and($appointment->canBeCancelled())->toBeTrue()
        ->and($appointment->isWalkIn())->toBeTrue()
        ->and($appointment->customerDisplayName())->toBe('Cliente sem conta');

    $appointment->setRelation('customer', null);
    $appointment->walk_in_name = null;
    expect($appointment->customerDisplayName())->toBe('Walk-in');

    $appointment->setRelation('payments', collect());

    $appointment->shouldReceive('save')->twice()->andReturnTrue();
    $appointment->confirmAppointment();

    // Confirmada mas por pagar: não se pode concluir.
    expect($appointment->isConfirmed())->toBeTrue()
        ->and($appointment->canBeCompleted())->toBeFalse();

    // Depois de paga, já se pode.
    $appointment->setRelation('payments', collect([new \App\Models\Payment(['status' => 'paid'])]));
    expect($appointment->canBeCompleted())->toBeTrue();

    $appointment->completeAppointment();
    expect($appointment->isCompleted())->toBeTrue()
        ->and($appointment->canBeCancelled())->toBeFalse();

    expect(fn () => $appointment->confirmAppointment())->toThrow(Exception::class)
        ->and(fn () => $appointment->completeAppointment())->toThrow(Exception::class)
        ->and(fn () => $appointment->cancelAppointment())->toThrow(Exception::class);

    $cancelled = new Appointment(['status' => Status::Cancelled]);
    expect($cancelled->isCancelled())->toBeTrue()
        ->and($cancelled->canBeCancelled())->toBeFalse();
});

test('review policy allows public reading and limits updates and deletes to the author', function () {
    $author = new User;
    $author->id = 10;
    $other = new User;
    $other->id = 11;
    $review = new Review(['reviewer_id' => 10]);
    $policy = new ReviewPolicy;

    expect($policy->viewAny($author))->toBeTrue()
        ->and($policy->view($other, $review))->toBeTrue()
        ->and($policy->create($other))->toBeTrue()
        ->and($policy->update($author, $review))->toBeTrue()
        ->and($policy->update($other, $review))->toBeFalse()
        ->and($policy->delete($author, $review))->toBeTrue()
        ->and($policy->delete($other, $review))->toBeFalse();
});

test('schedule block exposes its all-day state', function () {
    expect((new ScheduleBlock(['all_day' => true]))->isAllDay())->toBeTrue()
        ->and((new ScheduleBlock(['all_day' => false]))->isAllDay())->toBeFalse();
});
