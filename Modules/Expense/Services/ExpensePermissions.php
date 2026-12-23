<?php

namespace Modules\Expense\Services;

/** Who may do what, read from config('expense.permissions') by role_id. */
final class ExpensePermissions
{
    public const ALL = ['view', 'approve', 'pay', 'manage', 'export'];

    public static function allows($user, string $permission): bool
    {
        if (! $user) {
            return false;
        }

        $roles = array_map('intval', (array) config("expense.permissions.{$permission}", []));

        return in_array((int) $user->role_id, $roles, true);
    }

    /** @return array<string, bool> */
    public static function all($user): array
    {
        $out = [];
        foreach (self::ALL as $permission) {
            $out[$permission] = self::allows($user, $permission);
        }

        return $out;
    }
}
