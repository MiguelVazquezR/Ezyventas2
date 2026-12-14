<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckOnboardingStatus;
use App\Http\Middleware\CheckSubscriptionStatus;
use App\Http\Middleware\EnsureSubscriptionScope;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class FinancialReportIndexTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            CheckOnboardingStatus::class,
            CheckSubscriptionStatus::class,
            EnsureSubscriptionScope::class,
        ]);
    }

    #[Test]
    public function it_renders_the_report_with_insights_and_the_active_branch(): void
    {
        Permission::create([
            'name' => 'financial_reports.access',
            'module' => 'Reportes financieros',
            'guard_name' => 'web',
        ]);

        $branch = Branch::factory()->create();
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $user->givePermissionTo('financial_reports.access');

        $response = $this->actingAs($user)->get(route('financial-control.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('FinancialControl/Index')
            ->where('selectedBranchId', $branch->id)
            ->has('branches', 1)
            ->has('insights.trend.labels')
            ->has('insights.topProducts')
            ->has('insights.categories')
            ->has('insights.customers')
            ->has('insights.heatmap.values')
            ->has('insights.grossProfit.current')
            ->has('kpis.salesCount.current'));
    }
}
