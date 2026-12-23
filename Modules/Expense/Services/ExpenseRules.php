<?php

namespace Modules\Expense\Services;

/**
 * Small rules kept free of Laravel so they can be tested on their own.
 */
final class ExpenseRules
{
    /** Message when a claim breaks its category's limits, or null when it is fine. */
    public static function limitError(
        ?float $maxPerClaim,
        ?float $monthlyLimit,
        float $amount,
        float $usedThisMonth,
        string $category
    ): ?string {
        if ($maxPerClaim !== null && round($amount, 2) > round($maxPerClaim, 2)) {
            return sprintf('%s claims are limited to %s each.', $category, self::fmt($maxPerClaim));
        }

        if ($monthlyLimit !== null && round($usedThisMonth + $amount, 2) > round($monthlyLimit, 2)) {
            return sprintf(
                '%s is limited to %s per month. You have already claimed %s this month, so at most %s more can be claimed.',
                $category,
                self::fmt($monthlyLimit),
                self::fmt($usedThisMonth),
                self::fmt(max($monthlyLimit - $usedThisMonth, 0))
            );
        }

        return null;
    }

    /**
     * What changed between two versions of a claim: [field => [old, new]].
     * Numbers are compared as numbers, so 100 and "100.00" are the same.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public static function diff(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $key => $new) {
            $old = $before[$key] ?? null;
            if (self::normalise($old) !== self::normalise($new)) {
                $changes[$key] = [$old, $new];
            }
        }

        return $changes;
    }

    /** One readable line for the history list, built from the action and what was recorded. */
    public static function historySummary(string $action, array $changes): string
    {
        switch ($action) {
            case 'submitted':
            case 'resubmitted':
                return isset($changes['amount']) ? 'Claimed '.self::fmt((float) $changes['amount']) : '';

            case 'edited':
                $parts = [];
                foreach ($changes as $key => $value) {
                    if ($key === 'receipts') {
                        $parts[] = 'receipts (+'.($value['added'] ?? 0).' / -'.($value['removed'] ?? 0).')';
                    } elseif ($key === 'amount') {
                        $parts[] = 'amount '.self::fmt((float) $value[0]).' to '.self::fmt((float) $value[1]);
                    } else {
                        $parts[] = self::label($key);
                    }
                }

                return $parts ? 'Changed: '.implode(', ', $parts) : '';

            case 'approved':
                if (! isset($changes['approved_amount'])) {
                    return 'Approved';
                }
                $text = 'Approved '.self::fmt((float) $changes['approved_amount']);
                if (isset($changes['claimed']) && round((float) $changes['claimed'], 2) !== round((float) $changes['approved_amount'], 2)) {
                    $text .= ' (claimed '.self::fmt((float) $changes['claimed']).')';
                }

                return $text;

            case 'rejected':
                return 'Rejected';

            case 'reimbursed':
                $text = 'Paid '.self::fmt((float) ($changes['amount'] ?? 0));
                if (! empty($changes['payment_method'])) {
                    $text .= ' by '.str_replace('_', ' ', $changes['payment_method']);
                }
                if (! empty($changes['payment_reference'])) {
                    $text .= ' (ref '.$changes['payment_reference'].')';
                }
                if (! empty($changes['reimbursed_at'])) {
                    $text .= ' on '.$changes['reimbursed_at'];
                }

                return $text;

            case 'cancelled':
                return 'Cancelled by the employee';
        }

        return '';
    }

    public static function fmt(float $n): string
    {
        return number_format($n, 2);
    }

    private static function label(string $key): string
    {
        return [
            'category_id' => 'category',
            'expense_date' => 'date',
        ][$key] ?? str_replace('_', ' ', $key);
    }

    private static function normalise($value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return is_numeric($value) ? number_format((float) $value, 2, '.', '') : trim((string) $value);
    }
}
