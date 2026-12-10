<?php

declare(strict_types=1);

use App\Enums\PaymentStatus;
use App\Models\Inspection;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Payments\MonnifyFake;

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2026-12-10 12:00:00');
});

function pendingPaymentMinutesAgo(int $minutes): Payment
{
    return Payment::factory()->forInspection(Inspection::factory()->complete()->create())->create([
        'status' => PaymentStatus::Pending,
        'created_at' => now()->subMinutes($minutes),
    ]);
}

test('a payment the contractor completed but never returned from gets its ticket without a webhook', function () {
    MonnifyFake::fake(fn (string $reference) => MonnifyFake::transaction($reference));
    $payment = pendingPaymentMinutesAgo(5);

    $this->artisan('payments:check-pending')->assertSuccessful()->expectsOutputToContain('Paid 1');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Paid)
        ->and($payment->inspection->fresh()->ticket_no)->not->toBeNull();
});

test('payments still open at Monnify stay pending and are never abandoned here', function () {
    MonnifyFake::fake(fn (string $reference) => MonnifyFake::transaction($reference, 'PENDING', 0));
    $payment = pendingPaymentMinutesAgo(30);

    $this->artisan('payments:check-pending')->assertSuccessful()->expectsOutputToContain('still pending 1');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Pending);
});

test('only payments between two minutes and 24 hours old are checked', function () {
    MonnifyFake::fake(fn (string $reference) => MonnifyFake::transaction($reference));
    $justStarted = pendingPaymentMinutesAgo(1);
    $old = pendingPaymentMinutesAgo(25 * 60);

    $this->artisan('payments:check-pending')->assertSuccessful()->expectsOutputToContain('Paid 0');

    expect($justStarted->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and($old->fresh()->status)->toBe(PaymentStatus::Pending);
});

test('nothing changes while Monnify is unreachable', function () {
    MonnifyFake::configure();
    Http::fake(['sandbox.monnify.com/*' => Http::response('Service unavailable', 503)]);
    $payment = pendingPaymentMinutesAgo(10);

    $this->artisan('payments:check-pending')->assertSuccessful()->expectsOutputToContain('skipped 1');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Pending);
});
