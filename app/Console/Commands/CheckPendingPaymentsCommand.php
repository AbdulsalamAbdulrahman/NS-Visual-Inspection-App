<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Payments\CheckPendingPayments;
use Illuminate\Console\Command;

class CheckPendingPaymentsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'payments:check-pending';

    /**
     * @var string
     */
    protected $description = 'Ask Monnify about payments pending for up to 24 hours and finalise the paid ones';

    public function handle(CheckPendingPayments $check): int
    {
        $counts = $check->handle();

        $this->info(sprintf(
            'Paid %d, failed %d, still pending %d, skipped %d (Monnify unavailable).',
            $counts['paid'],
            $counts['failed'],
            $counts['pending'],
            $counts['skipped'],
        ));

        return self::SUCCESS;
    }
}
