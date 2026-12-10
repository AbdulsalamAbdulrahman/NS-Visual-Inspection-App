<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\SettlementParty as Party;
use App\Models\SettlementParty;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Splits an inspection fee by the settlement ratios. Shares round down to the
 * kobo and the remainder goes to Admin & KE HQ.
 */
final class Settlement
{
    /**
     * @return list<array{party: Party, contractor_id: int|null, percentage_bp: int, amount_kobo: int, sub_account_code: string|null}>
     */
    public static function split(int $feeKobo, User $inspector): array
    {
        $rows = [];

        foreach (SettlementParty::query()->orderBy('id')->get() as $party) {
            $isInspector = $party->key === Party::Inspector;

            $rows[] = [
                'party' => $party->key,
                'contractor_id' => $isInspector ? $inspector->id : null,
                'percentage_bp' => $party->percentage_bp,
                'amount_kobo' => intdiv($feeKobo * $party->percentage_bp, 10_000),
                'sub_account_code' => $isInspector ? $inspector->contractorProfile?->sub_account_code : $party->sub_account_code,
            ];
        }

        $remainder = $feeKobo - array_sum(array_column($rows, 'amount_kobo'));

        return array_map(function (array $row) use ($remainder): array {
            if ($row['party'] === Party::AdminHq) {
                $row['amount_kobo'] += $remainder;
            }

            return $row;
        }, $rows);
    }

    /**
     * Monnify's incomeSplitConfig. Every share goes to its party's sub-account
     * and the checkout charge to the charges sub-account, which bears
     * Monnify's fee, so the main (merchant) account keeps nothing.
     *
     * @param  list<array{party: Party, contractor_id: int|null, percentage_bp: int, amount_kobo: int, sub_account_code: string|null}>  $rows
     * @return list<array{subAccountCode: string, feePercentage: int, feeBearer: bool, splitAmount: float}>
     *
     * @throws ValidationException when a party or the charges account has no sub-account yet
     */
    public static function monnifyConfig(array $rows, int $chargeKobo): array
    {
        $chargesAccount = config('services.monnify.charges_sub_account');

        if (! is_string($chargesAccount) || $chargesAccount === '') {
            throw ValidationException::withMessages(['inspection' => "Payment can't start: no settlement account for checkout charges. Contact the New Service Department."]);
        }

        $config = [];

        foreach ($rows as $row) {
            if ($row['amount_kobo'] === 0) {
                continue;
            }

            if (blank($row['sub_account_code'])) {
                throw ValidationException::withMessages(['inspection' => "Payment can't start: no settlement account for {$row['party']->label()}. Contact the New Service Department."]);
            }

            $config[] = [
                'subAccountCode' => (string) $row['sub_account_code'],
                'feePercentage' => 0,
                'feeBearer' => false,
                'splitAmount' => round($row['amount_kobo'] / 100, 2),
            ];
        }

        $config[] = [
            'subAccountCode' => $chargesAccount,
            'feePercentage' => 100,
            'feeBearer' => true,
            'splitAmount' => round($chargeKobo / 100, 2),
        ];

        // Parties may share a bank account (and so a sub-account); Monnify takes
        // each sub-account once, so their amounts are added together.
        $merged = [];

        foreach ($config as $entry) {
            $code = $entry['subAccountCode'];

            if (! isset($merged[$code])) {
                $merged[$code] = $entry;

                continue;
            }

            $merged[$code]['splitAmount'] = round($merged[$code]['splitAmount'] + $entry['splitAmount'], 2);

            if ($entry['feeBearer']) {
                $merged[$code]['feeBearer'] = true;
                $merged[$code]['feePercentage'] = 100;
            }
        }

        return array_values($merged);
    }
}
