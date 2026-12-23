<?php

namespace Modules\Expense\Services;

use InvalidArgumentException;

/**
 * The rules of a claim's life, kept free of Laravel so they are easy to test.
 *
 *   pending  -> approved | rejected | cancelled
 *   approved -> reimbursed
 *   rejected, reimbursed, cancelled are final.
 */
final class ExpenseWorkflow
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const REIMBURSED = 'reimbursed';
    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::PENDING, self::APPROVED, self::REJECTED, self::REIMBURSED, self::CANCELLED];

    private const NEXT = [
        self::PENDING => [self::APPROVED, self::REJECTED, self::CANCELLED],
        self::APPROVED => [self::REIMBURSED],
        self::REJECTED => [],
        self::REIMBURSED => [],
        self::CANCELLED => [],
    ];

    public static function can(string $from, string $to): bool
    {
        return in_array($to, self::NEXT[$from] ?? [], true);
    }

    /**
     * What the company will pay: the claimed amount by default, or a lower amount the reviewer chose.
     * It can never be zero, negative or higher than the claim.
     */
    public static function resolveApprovedAmount(float $claimed, ?float $approved): float
    {
        if ($approved === null) {
            return round($claimed, 2);
        }

        if ($approved <= 0 || round($approved, 2) > round($claimed, 2)) {
            throw new InvalidArgumentException('The approved amount must be more than zero and not more than the claimed amount.');
        }

        return round($approved, 2);
    }
}
