<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\Monnify\MonnifyClient;
use App\Services\Monnify\MonnifyException;
use Illuminate\Support\Facades\Log;

/**
 * Asks Monnify about recent pending payments, so a contractor who paid and
 * closed the checkout before returning still gets a ticket within minutes,
 * even with no webhook (KAEDCO's Monnify account sends its webhooks to KEMAP).
 * Never abandons: payments:abandon-stale does that after 24 hours.
 */
class CheckPendingPayments
{
    public function __construct(
        private readonly VerifyPayment $verify,
        private readonly MonnifyClient $monnify,
    ) {}

    /**
     * @return array{paid: int, failed: int, pending: int, skipped: int}
     */
    public function handle(int $minMinutes = 2, int $maxHours = 24): array
    {
        $counts = ['paid' => 0, 'failed' => 0, 'pending' => 0, 'skipped' => 0];

        if (! $this->monnify->isConfigured()) {
            return $counts;
        }

        Payment::query()
            ->where('status', PaymentStatus::Pending)
            ->where('created_at', '<', now()->subMinutes($minMinutes))
            ->where('created_at', '>=', now()->subHours($maxHours))
            ->with('inspection')
            ->lazyById(100)
            ->each(function (Payment $payment) use (&$counts): void {
                try {
                    $status = $this->verify->handle($payment);
                } catch (MonnifyException $e) {
                    Log::warning('Pending payment not checked; Monnify unavailable.', ['payment' => $payment->payment_reference, 'error' => $e->getMessage()]);
                    $counts['skipped']++;

                    return;
                }

                $key = match ($status) {
                    PaymentStatus::Paid => 'paid',
                    PaymentStatus::Failed => 'failed',
                    default => 'pending',
                };
                $counts[$key]++;
            });

        return $counts;
    }
}
