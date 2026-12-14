<?php

namespace Tests\Feature;

use App\Enums\TransactionStatus;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Transaction;
use App\Services\FinancialReports\SalesInsightsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SalesInsightsServiceTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create();
    }

    #[Test]
    public function it_builds_product_and_category_rankings_with_gross_profit(): void
    {
        $shoes = Category::factory()->create([
            'subscription_id' => $this->branch->subscription_id,
            'name' => 'Zapatos',
        ]);
        $pants = Category::factory()->create([
            'subscription_id' => $this->branch->subscription_id,
            'name' => 'Pantalones',
        ]);

        $shoe = Product::factory()->create([
            'name' => 'Zapato casual',
            'category_id' => $shoes->id,
            'selling_price' => 300,
            'cost_price' => 100,
        ]);
        $pant = Product::factory()->create([
            'name' => 'Pantalón mezclilla',
            'category_id' => $pants->id,
            'selling_price' => 300,
            'cost_price' => 50,
        ]);

        $this->createSale($this->branch->id, Carbon::parse('2026-12-02 11:00:00'), [
            $this->item($shoe, 2, 300),
        ]);
        $this->createSale($this->branch->id, Carbon::parse('2026-12-03 12:00:00'), [
            $this->item($pant, 1, 300),
        ]);

        $insights = $this->service('2026-12-01', '2026-12-31')->generate();
        $profit = $this->service('2026-12-01', '2026-12-31')
            ->getGrossProfitFor(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));

        $this->assertSame('Zapato casual', $insights['topProducts'][0]['name']);
        $this->assertEqualsWithDelta(2, $insights['topProducts'][0]['quantity'], 0.001);
        $this->assertEqualsWithDelta(600, $insights['topProducts'][0]['total'], 0.01);

        $this->assertCount(2, $insights['categories']);
        $this->assertSame('Zapatos', $insights['categories'][0]['name']);
        $this->assertEqualsWithDelta(66.7, $insights['categories'][0]['percentage'], 0.1);
        $this->assertEqualsWithDelta(33.3, $insights['categories'][1]['percentage'], 0.1);

        $this->assertEqualsWithDelta(900, $profit['revenue'], 0.01);
        $this->assertEqualsWithDelta(250, $profit['cost'], 0.01);
        $this->assertEqualsWithDelta(650, $profit['profit'], 0.01);

        $this->assertCount(31, $insights['trend']['labels']);
        $this->assertEqualsWithDelta(900, array_sum($insights['trend']['sales']), 0.01);
        $this->assertSame(2, array_sum($insights['trend']['transactions']));
        $this->assertEqualsWithDelta(650, array_sum($insights['trend']['profit']), 0.01);
    }

    #[Test]
    public function it_lists_top_customers_and_counts_sales_without_customer(): void
    {
        $customer = Customer::factory()->create([
            'branch_id' => $this->branch->id,
            'name' => 'María Fernanda',
        ]);

        $this->createSale($this->branch->id, Carbon::parse('2026-12-10 13:00:00'), [
            $this->item(Product::factory()->create(['cost_price' => 10]), 1, 500),
        ], $customer->id);

        $anonymous = $this->createSale($this->branch->id, Carbon::parse('2026-12-11 14:00:00'), [
            $this->item(Product::factory()->create(['cost_price' => 10]), 1, 200),
        ]);

        $insights = $this->service('2026-12-01', '2026-12-31')->generate();

        $this->assertCount(1, $insights['customers']);
        $this->assertSame('María Fernanda', $insights['customers'][0]['name']);
        $this->assertSame(1, $insights['customers'][0]['purchases']);
        $this->assertEqualsWithDelta(500, $insights['customers'][0]['total'], 0.01);
        $this->assertSame(1, $insights['salesWithoutCustomer']);
        $this->assertSame($anonymous->id, Transaction::whereNull('customer_id')->first()->id);
    }

    #[Test]
    public function it_builds_the_weekday_hour_heatmap_for_a_single_day(): void
    {
        $moment = Carbon::parse('2026-12-14 10:00:00');
        $product = Product::factory()->create(['cost_price' => 20]);

        $this->createSale($this->branch->id, $moment, [
            $this->item($product, 1, 450),
        ]);

        $insights = $this->service($moment->toDateString(), $moment->toDateString())->generate();

        $this->assertCount(24, $insights['trend']['labels']);
        $this->assertEqualsWithDelta(450, $insights['trend']['sales'][10], 0.01);
        $this->assertSame(1, $insights['trend']['transactions'][10]);

        $this->assertCount(7, $insights['heatmap']['values']);
        $this->assertCount(13, $insights['heatmap']['hours']);

        $dayIndex = $moment->dayOfWeekIso - 1;
        $this->assertEqualsWithDelta(450, $insights['heatmap']['values'][$dayIndex][2], 0.01);
        $this->assertSame(1, $insights['heatmap']['counts'][$dayIndex][2]);
        $this->assertEqualsWithDelta(450, $insights['heatmap']['max'], 0.01);
        $this->assertEqualsWithDelta(450, $insights['heatmap']['total'], 0.01);
    }

    #[Test]
    public function it_builds_the_detailed_product_ranking_with_margin_per_row(): void
    {
        $shoes = Category::factory()->create([
            'subscription_id' => $this->branch->subscription_id,
            'name' => 'Zapatos',
        ]);
        $pants = Category::factory()->create([
            'subscription_id' => $this->branch->subscription_id,
            'name' => 'Pantalones',
        ]);
        $shirts = Category::factory()->create([
            'subscription_id' => $this->branch->subscription_id,
            'name' => 'Playeras',
        ]);

        $shoe = Product::factory()->create([
            'name' => 'Zapato de vestir',
            'category_id' => $shoes->id,
            'cost_price' => 532.62,
        ]);
        $pant = Product::factory()->create([
            'name' => 'Pantalón de mezclilla',
            'category_id' => $pants->id,
            'cost_price' => 240.24,
        ]);
        $shirt = Product::factory()->create([
            'name' => 'Playera básica',
            'category_id' => $shirts->id,
            'cost_price' => 20.55,
        ]);

        $this->createSale($this->branch->id, Carbon::parse('2026-12-02 11:00:00'), [
            $this->item($shoe, 1, 599),
            $this->item($pant, 1, 299),
        ]);
        $this->createSale($this->branch->id, Carbon::parse('2026-12-03 12:00:00'), [
            $this->item($shirt, 1, 149),
        ]);

        $report = $this->service('2026-12-01', '2026-12-31')
            ->getProductPerformanceReport('sales');

        $this->assertSame(3, $report['kpis']['products']);
        $this->assertEqualsWithDelta(3, $report['kpis']['units'], 0.001);
        $this->assertEqualsWithDelta(1047, $report['kpis']['sales'], 0.01);
        $this->assertEqualsWithDelta(253.59, $report['kpis']['profit'], 0.01);
        $this->assertEqualsWithDelta(24.2, $report['kpis']['margin'], 0.1);
        $this->assertSame(2, $report['kpis']['tickets']);

        $this->assertSame('Zapato de vestir', $report['rows'][0]['name']);
        $this->assertSame('Zapatos', $report['rows'][0]['category']);
        $this->assertEqualsWithDelta(66.38, $report['rows'][0]['profit'], 0.01);
        $this->assertEqualsWithDelta(11.1, $report['rows'][0]['margin'], 0.1);

        $this->assertSame('Playera básica', $report['rows'][2]['name']);
        $this->assertEqualsWithDelta(128.45, $report['rows'][2]['profit'], 0.01);
        $this->assertEqualsWithDelta(86.2, $report['rows'][2]['margin'], 0.1);
        $this->assertEqualsWithDelta(599, $report['max']['sales'], 0.01);

        $byProfit = $this->service('2026-12-01', '2026-12-31')
            ->getProductPerformanceReport('profit');

        $this->assertSame('Playera básica', $byProfit['rows'][0]['name']);
        $this->assertSame('profit', $byProfit['sort']);
        $this->assertEqualsWithDelta(128.45, $byProfit['max']['profit'], 0.01);
    }

    private function service(string $startDate, string $endDate): SalesInsightsService
    {
        return new SalesInsightsService(
            $this->branch->id,
            Carbon::parse($startDate),
            Carbon::parse($endDate),
        );
    }

    private function item(Product $product, float $quantity, float $unitPrice): array
    {
        return [
            'type' => Product::class,
            'id' => $product->id,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'line_total' => $quantity * $unitPrice,
        ];
    }

    private function createSale(int $branchId, Carbon $createdAt, array $items, ?int $customerId = null): Transaction
    {
        $subtotal = collect($items)->sum('line_total');

        $transaction = Transaction::factory()->create([
            'branch_id' => $branchId,
            'customer_id' => $customerId,
            'status' => TransactionStatus::COMPLETED,
            'subtotal' => $subtotal,
            'total_discount' => 0,
            'total_tax' => 0,
            'created_at' => $createdAt,
        ]);

        foreach ($items as $item) {
            DB::table('transactions_items')->insert([
                'transaction_id' => $transaction->id,
                'itemable_type' => $item['type'],
                'itemable_id' => $item['id'],
                'description' => 'Test item',
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'discount_amount' => 0,
                'tax_amount' => 0,
                'line_total' => $item['line_total'],
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
        }

        return $transaction;
    }
}
