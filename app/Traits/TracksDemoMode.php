<?php

namespace App\Traits;

use App\Services\Demo\DemoModeState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Marks the rows created while the trial mode ("modo prueba") is active.
 *
 * The flag is decided when the row is created, never read again, so a sale made
 * during the trial stays removable after the trial is disabled and, the other
 * way around, a row created before the trial is never touched by the teardown.
 * An explicit `is_demo` in the attributes always wins, which is how the trial
 * seeder marks its own records.
 */
trait TracksDemoMode
{
    public static function bootTracksDemoMode(): void
    {
        static::creating(function (Model $model): void {
            if (array_key_exists('is_demo', $model->getAttributes())) {
                return;
            }

            $model->setAttribute('is_demo', $model->isDemoModeActiveOnBranch());
        });
    }

    public function scopeDemo(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_demo'), true);
    }

    public function scopeNotDemo(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_demo'), false);
    }

    /**
     * Branch the row belongs to. Models without a `branch_id` column override
     * this to resolve the branch through their parent.
     */
    protected function demoModeBranchId(): ?int
    {
        $branchId = $this->getAttribute('branch_id');

        return $branchId === null ? null : (int) $branchId;
    }

    /**
     * Whether the subscription that owns the row currently runs the trial mode.
     */
    protected function isDemoModeActiveOnBranch(): bool
    {
        return app(DemoModeState::class)->isEnabledForBranch($this->demoModeBranchId());
    }
}
