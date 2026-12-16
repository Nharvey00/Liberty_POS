<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class BranchContextService
{
    public const SESSION_KEY = 'active_branch_id';

    /**
     * Resolve the active branch filter ID for read queries (Dashboard, Reports, Lists).
     * - Cashiers (Level 1) & Managers (Level 2): strictly locked to their assigned branch_id.
     * - Owners (Level 3): returns null when viewing "All Branches" (consolidated),
     *   or the selected numeric branch_id when switched to a specific store.
     */
    public static function activeBranchId(?User $user = null): ?int
    {
        $user = $user ?? Auth::user();

        if (!$user) {
            return null;
        }

        if (!$user->isOwner()) {
            return (int) ($user->branch_id ?: Branch::defaultBranchId());
        }

        // Owner (Level 3): read session branch switcher if available
        if (app()->bound('request') && request()->hasSession()) {
            $selected = request()->session()->get(self::SESSION_KEY, 'all');
            if ($selected !== null && $selected !== 'all' && is_numeric($selected)) {
                $branchId = (int) $selected;
                if (!Schema::hasTable('branches') || Branch::where('id', $branchId)->exists()) {
                    return $branchId;
                }
            }
        }

        return null;
    }

    /**
     * Resolve the concrete physical branch ID for write operations
     * (POS Checkout, Stock-In, Stock-Out, Tank Loan).
     */
    public static function operationalBranchId(?int $explicitBranchId = null, ?User $user = null): int
    {
        $user = $user ?? Auth::user();

        // Cashiers and Managers can NEVER override their assigned store
        if ($user && !$user->isOwner()) {
            return (int) ($user->branch_id ?: Branch::defaultBranchId());
        }

        if ($explicitBranchId && (!Schema::hasTable('branches') || Branch::where('id', $explicitBranchId)->exists())) {
            return (int) $explicitBranchId;
        }

        $active = self::activeBranchId($user);
        if ($active !== null) {
            return $active;
        }

        if ($user && $user->branch_id) {
            return (int) $user->branch_id;
        }

        return Branch::defaultBranchId();
    }

    /**
     * True when an Owner is viewing consolidated company-wide ("All Branches") mode.
     */
    public static function isConsolidated(?User $user = null): bool
    {
        $user = $user ?? Auth::user();
        return $user !== null && $user->isOwner() && self::activeBranchId($user) === null;
    }

    /**
     * Active Branch model when scoped to a single branch, or null when in All Branches mode.
     */
    public static function activeBranch(?User $user = null): ?Branch
    {
        if (!Schema::hasTable('branches')) {
            return null;
        }

        $branchId = self::activeBranchId($user);
        return $branchId ? Branch::find($branchId) : null;
    }

    /**
     * Concrete Branch model for operational forms (POS, Stock-In, Stock-Out).
     */
    public static function operationalBranch(?int $explicitBranchId = null, ?User $user = null): ?Branch
    {
        if (!Schema::hasTable('branches')) {
            return null;
        }

        return Branch::find(self::operationalBranchId($explicitBranchId, $user));
    }

    /**
     * All active branches ordered by ID.
     */
    public static function allActiveBranches(): Collection
    {
        if (!Schema::hasTable('branches')) {
            return collect();
        }

        return Branch::active()->orderBy('id')->get();
    }
}
