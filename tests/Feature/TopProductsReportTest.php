<?php

namespace Tests\Feature;

use App\Enums\TransactionStatus;
use App\Http\Middleware\CheckOnboardingStatus;
use App\Http\Middleware\CheckSubscriptionStatus;
use App\Http\Middleware\EnsureSubscriptionScope;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TopProductsReportTest extends TestCase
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
    public function it_renders_the_detailed_product_report_for_the_active_branch(): void
    {
        Permission::create([
            'name' => 'financial_reports.access',
            'module' => 'Reportes financieros',
            'guard_name' => 'web',
        ]);

        $branch = Branch::factory()->create();
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $user->givePermissionTo('financial_reports.access');

        $expensive = Product::factory()->create([
            'name' => 'Zapato de vestir',
            'cost_price' => 532.62,
        ]);
        $profitable = Product::factory()->create([
            'name' => 'Playera básica',
            'cost_price' => 10,
        ]);

        $this->createSale($branch->id, Carbon::parse('2026-12-02 11:00:00'), [
            [$expensive, 1, 599],
            [$profitable, 2, 149],
        ]);

        $response = $this->actingAs($user)->get(route('financial-control.top-products', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'sort' => 'profit',
        ]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('FinancialControl/TopProducts')
            ->where('selectedBranchId', $branch->id)
            ->where('filters.startDate', '2026-12-01')
            ->where('filters.endDate', '2026-12-31')
            ->where('report.sort', 'profit')
            ->where('report.kpis.products', 2)
            ->where('report.kpis.sales', 897)
            ->where('report.rows.0.name', 'Playera básica')
            ->where('report.rows.0.profit', 278)
            ->where('report.rows.0.margin', 93.3)
            ->has('branches', 1)
            ->has('report.rows'));
    }

    #[Test]
    public function it_ignores_a_branch_outside_the_user_scope(): void
    {
        Permission::create([
            'name' => 'financial_reports.access',
            'module' => 'Reportes financieros',
            'guard_name' => 'web',
        ]);

        $branch = Branch::factory()->create();
        $otherBranch = Branch::factory()->create();
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $user->givePermissionTo('financial_reports.access');

        $response = $this->actingAs($user)->get(route('financial-control.top-products', [
            'branch_id' => $otherBranch->id,
        ]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('FinancialControl/TopProducts')
            ->where('selectedBranchId', $branch->id));
    }

    #[Test]
    public function it_exports_the_detailed_product_ranking(): void
    {
        Permission::create([
            'name' => 'financial_reports.access',
            'module' => 'Reportes financieros',
            'guard_name' => 'web',
        ]);

        $branch = Branch::factory()->create();
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $user->givePermissionTo('financial_reports.access');

        $product = Product::factory()->create([
            'name' => 'Producto exportable',
            'cost_price' => 25,
        ]);

        $this->createSale($branch->id, Carbon::parse('2026-12-02 11:00:00'), [
            [$product, 1, 100],
        ]);

        $response = $this->actingAs($user)->get(route('financial-control.top-products.export', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'sort' => 'profit',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));
    }

    /**
     * @param  array<int, array{0: Product, 1: float, 2: float}>  $items
     */
    private function createSale(int $branchId, Carbon $createdAt, array $items): Transaction
    {
        $subtotal = collect($items)->sum(fn (array $item) => $item[1] * $item[2]);

        $transaction = Transaction::factory()->create([
            'branch_id' => $branchId,
            'status' => TransactionStatus::COMPLETED,
            'subtotal' => $subtotal,
            'total_discount' => 0,
            'total_tax' => 0,
            'created_at' => $createdAt,
        ]);

        foreach ($items as [$product, $quantity, $unitPrice]) {
            DB::table('transactions_items')->insert([
                'transaction_id' => $transaction->id,
                'itemable_type' => Product::class,
                'itemable_id' => $product->id,
                'description' => $product->name,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'line_total' => $quantity * $unitPrice,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
        }

        return $transaction;
    }
}
