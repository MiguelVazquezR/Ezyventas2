<?php

namespace App\Services\FinancialReports;

use App\Models\Branch;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Resolves the branch and date range shared by every financial report. Keeping
 * the permission scoping here guarantees the dashboard and its detail pages
 * always agree on which branch a user is allowed to query.
 */
class FinancialReportScopeService
{
    public function availableBranches(User $user): Collection
    {
        $query = Branch::where('subscription_id', $user->branch->subscription_id);

        if (! $user->isOwner()) {
            $query->where('id', $user->branch_id);
        }

        return $query->orderByDesc('is_main')->orderBy('name')->get(['id', 'name', 'is_main']);
    }

    public function resolveBranchId(?int $requested, Collection $branches, int $fallback): int
    {
        if ($requested !== null && $branches->contains('id', $requested)) {
            return $requested;
        }

        if ($branches->contains('id', $fallback)) {
            return $fallback;
        }

        return (int) $branches->first()?->id;
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    public function resolvePeriod(array $validated): array
    {
        $range = $validated['range'] ?? (isset($validated['start_date']) ? 'custom' : 'month');

        if (isset($validated['start_date'], $validated['end_date'])) {
            return [
                Carbon::parse($validated['start_date'])->startOfDay(),
                Carbon::parse($validated['end_date'])->endOfDay(),
                $range,
            ];
        }

        [$startDate, $endDate] = match ($range) {
            'week' => [Carbon::today()->startOfWeek(Carbon::MONDAY), Carbon::today()->endOfWeek(Carbon::SUNDAY)],
            'month' => [Carbon::today()->startOfMonth(), Carbon::today()->endOfMonth()],
            'year' => [Carbon::today()->startOfYear(), Carbon::today()->endOfYear()],
            default => [Carbon::today()->startOfDay(), Carbon::today()->endOfDay()],
        };

        return [$startDate, $endDate, $range];
    }
}
