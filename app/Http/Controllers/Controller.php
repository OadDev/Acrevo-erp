<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;

abstract class Controller
{
    use AuthorizesRequests;

    /**
     * Editing/removing already-recorded records is restricted to Admins,
     * so a mistaken entry elsewhere can't quietly rewrite site history.
     */
    protected function authorizeAdminOnly(): void
    {
        abort_unless(Auth::user()?->hasRole('Admin'), 403, 'Only Admins can edit or remove this record.');
    }

    /**
     * Gates correcting (editing/removing) an already-recorded Work Order
     * entry behind the same permission that already governs creating that
     * kind of entry - whoever a role lets create a Daily Checklist/Material
     * entry/etc. can also fix their own mistake in it, instead of every
     * correction being hardcoded to the Admin role regardless of what
     * permissions a role (built-in or custom) actually holds. Admin is
     * covered automatically, since the Admin role holds every permission.
     */
    protected function authorizeAnyPermission(string ...$permissions): void
    {
        $user = Auth::user();

        abort_unless($user && collect($permissions)->contains(fn ($permission) => $user->can($permission)), 403, 'You do not have permission to edit or remove this record.');
    }

    /**
     * The Company Ledger tracks company-side expenses against a work order.
     * Each action has its own permission - company_ledger.view / create /
     * edit / remove - held by Admin and Finance by default and grantable
     * to any other role or individual user.
     */
    protected function authorizeCompanyLedger(string $action): void
    {
        abort_unless(Auth::user()?->can("company_ledger.{$action}"), 403, 'You do not have permission for this Company Ledger action.');
    }
}
