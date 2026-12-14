<?php

namespace App\Services\FinancialReports;

use App\Enums\TransactionStatus;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Aggregates the sales insights shown on the financial dashboard: trend lines,
 * best sellers, category participation, top customers and the weekday/hour
 * heatmap. Every query is scoped to one branch and one date range so the cards
 * always reconcile with the KPI totals of FinancialReportService.
 */
class SalesInsightsService
{
    private Carbon $startDate;

    private Carbon $endDate;

    public function __construct(
        private readonly int $branchId,
        Carbon $startDate,
        Carbon $endDate,
    ) {
        $this->startDate = $startDate->copy()->startOfDay();
        $this->endDate = $endDate->copy()->endOfDay();
    }

    public function generate(): array
    {
        return [
            'trend' => $this->getTrend(),
            'topProducts' => $this->getTopProducts(),
            'categories' => $this->getSalesByCategory(),
            'customers' => $this->getTopCustomers(),
            'salesWithoutCustomer' => $this->countSalesWithoutCustomer(),
            'heatmap' => $this->getSalesHeatmap(),
        ];
    }

    /**
     * Revenue and cost of the product items sold in a period. Services are
     * excluded because they have no cost price: counting them as pure profit
     * would inflate the margin. The result feeds the "Ganancia" card.
     */
    public function getGrossProfitFor(Carbon $start, Carbon $end): array
    {
        $row = $this->productItemQuery($start->copy()->startOfDay(), $end->copy()->endOfDay())
            ->selectRaw('SUM(transactions_items.line_total) as revenue')
            ->selectRaw('SUM(COALESCE(direct_product.cost_price, variant_product.cost_price, 0) * transactions_items.quantity) as cost')
            ->first();

        $revenue = round((float) ($row->revenue ?? 0), 2);
        $cost = round((float) ($row->cost ?? 0), 2);
        $profit = round($revenue - $cost, 2);

        return [
            'revenue' => $revenue,
            'cost' => $cost,
            'profit' => $profit,
            'margin' => $revenue > 0 ? round(($profit / $revenue) * 100, 1) : 0,
        ];
    }

    private function excludedStatuses(): array
    {
        return [
            TransactionStatus::CANCELLED->value,
            TransactionStatus::REFUNDED->value,
            TransactionStatus::CHANGED->value,
        ];
    }

    private function salesQuery(?Carbon $start = null, ?Carbon $end = null): Builder
    {
        return Transaction::query()
            ->where('branch_id', $this->branchId)
            ->whereBetween('created_at', [$start ?? $this->startDate, $end ?? $this->endDate])
            ->whereNotIn('status', $this->excludedStatuses());
    }

    /**
     * Product items joined to their product (direct or through a variant) so
     * revenue, cost and category can be resolved in the same aggregate.
     */
    private function productItemQuery(?Carbon $start = null, ?Carbon $end = null): Builder
    {
        return TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transactions_items.transaction_id')
            ->leftJoin('products as direct_product', function ($join) {
                $join->on('direct_product.id', '=', 'transactions_items.itemable_id')
                    ->where('transactions_items.itemable_type', '=', Product::class);
            })
            ->leftJoin('product_attributes as variant', function ($join) {
                $join->on('variant.id', '=', 'transactions_items.itemable_id')
                    ->where('transactions_items.itemable_type', '=', ProductAttribute::class);
            })
            ->leftJoin('products as variant_product', 'variant_product.id', '=', 'variant.product_id')
            ->where('transactions.branch_id', $this->branchId)
            ->whereBetween('transactions.created_at', [$start ?? $this->startDate, $end ?? $this->endDate])
            ->whereNotIn('transactions.status', $this->excludedStatuses())
            ->whereIn('transactions_items.itemable_type', [Product::class, ProductAttribute::class]);
    }

    /**
     * Daily, monthly or hourly series depending on the period length. The
     * chart switches to hourly buckets for a single day and to monthly buckets
     * for ranges longer than a month, so the line never gets unreadable.
     */
    private function getTrend(): array
    {
        $days = (int) $this->startDate->diffInDays($this->endDate) + 1;

        if ($this->startDate->isSameDay($this->endDate)) {
            $granularity = 'hour';
            $buckets = [];
            foreach (range(0, 23) as $hour) {
                $buckets[] = ['key' => (string) $hour, 'label' => sprintf('%02d:00', $hour)];
            }
        } elseif ($days <= 31) {
            $granularity = 'day';
            $buckets = [];
            $cursor = $this->startDate->copy();
            while ($cursor->lte($this->endDate)) {
                $buckets[] = [
                    'key' => $cursor->format('Y-m-d'),
                    'label' => $cursor->format('j').' '.$this->monthAbbreviation((int) $cursor->format('n')),
                ];
                $cursor->addDay();
            }
        } else {
            $granularity = 'month';
            $buckets = [];
            $cursor = $this->startDate->copy()->startOfMonth();
            $lastMonth = $this->endDate->copy()->startOfMonth();
            while ($cursor->lte($lastMonth)) {
                $buckets[] = [
                    'key' => $cursor->format('Y-m'),
                    'label' => $this->monthAbbreviation((int) $cursor->format('n')).' '.$cursor->format('Y'),
                ];
                $cursor->addMonth();
            }
        }

        $salesRows = $this->salesQuery()
            ->selectRaw($this->bucketExpression($granularity).' as bucket')
            ->selectRaw('SUM(subtotal - total_discount + total_tax) as sales_total')
            ->selectRaw('COUNT(*) as transaction_count')
            ->groupBy('bucket')
            ->get()
            ->keyBy(fn ($row) => (string) $row->bucket);

        $profitRows = $this->productItemQuery()
            ->selectRaw($this->bucketExpression($granularity, 'transactions.').' as bucket')
            ->selectRaw('SUM(transactions_items.line_total) as revenue')
            ->selectRaw('SUM(COALESCE(direct_product.cost_price, variant_product.cost_price, 0) * transactions_items.quantity) as cost')
            ->groupBy('bucket')
            ->get()
            ->keyBy(fn ($row) => (string) $row->bucket);

        $labels = [];
        $sales = [];
        $transactions = [];
        $profit = [];

        foreach ($buckets as $bucket) {
            $salesRow = $salesRows->get($bucket['key']);
            $profitRow = $profitRows->get($bucket['key']);

            $labels[] = $bucket['label'];
            $sales[] = round((float) ($salesRow->sales_total ?? 0), 2);
            $transactions[] = (int) ($salesRow->transaction_count ?? 0);
            $profit[] = round((float) ($profitRow->revenue ?? 0) - (float) ($profitRow->cost ?? 0), 2);
        }

        return [
            'granularity' => $granularity,
            'labels' => $labels,
            'sales' => $sales,
            'transactions' => $transactions,
            'profit' => $profit,
        ];
    }

    private function bucketExpression(string $granularity, string $prefix = ''): string
    {
        $column = $prefix.'created_at';
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';

        return match ($granularity) {
            'hour' => $isSqlite ? "CAST(strftime('%H', {$column}) AS INTEGER)" : "HOUR({$column})",
            'month' => $isSqlite ? "strftime('%Y-%m', {$column})" : "DATE_FORMAT({$column}, '%Y-%m')",
            default => "DATE({$column})",
        };
    }

    /**
     * Best sellers by units. Simple products and variants of the same product
     * are merged so the list reads by product, not by SKU.
     */
    private function getTopProducts(int $limit = 5): array
    {
        $rows = $this->productItemQuery()
            ->select('transactions_items.itemable_id', 'transactions_items.itemable_type')
            ->selectRaw('SUM(transactions_items.quantity) as quantity')
            ->selectRaw('SUM(transactions_items.line_total) as total')
            ->groupBy('transactions_items.itemable_id', 'transactions_items.itemable_type')
            ->orderByDesc('quantity')
            ->get();

        $productIds = $rows->where('itemable_type', Product::class)->pluck('itemable_id')->unique();
        $variantIds = $rows->where('itemable_type', ProductAttribute::class)->pluck('itemable_id')->unique();

        $products = Product::with('media')->whereIn('id', $productIds)->get(['id', 'name', 'sku'])->keyBy('id');
        $variants = ProductAttribute::whereIn('id', $variantIds)
            ->with(['product' => fn ($query) => $query->select('id', 'name', 'sku')->with('media')])
            ->get()
            ->keyBy('id');

        $merged = [];

        foreach ($rows as $row) {
            $productId = null;
            $name = null;
            $sku = null;
            $image = null;

            if ($row->itemable_type === Product::class) {
                $product = $products->get($row->itemable_id);
                $productId = $product?->id;
                $name = $product?->name;
                $sku = $product?->sku;
                $image = $product?->getFirstMediaUrl('product-general-images') ?: null;
            } else {
                $variant = $variants->get($row->itemable_id);
                $productId = $variant?->product?->id;
                $name = $variant?->product?->name;
                $sku = $variant?->sku_suffix ?: $variant?->product?->sku;
                $image = $variant?->product?->getFirstMediaUrl('product-general-images') ?: null;
            }

            if (! $productId || ! $name) {
                continue;
            }

            $merged[$productId] ??= [
                'id' => (int) $productId,
                'name' => $name,
                'sku' => $sku,
                'image' => $image,
                'quantity' => 0.0,
                'total' => 0.0,
            ];

            $merged[$productId]['quantity'] += (float) $row->quantity;
            $merged[$productId]['total'] += (float) $row->total;
        }

        return collect($merged)
            ->map(fn ($item) => [
                'id' => $item['id'],
                'name' => $item['name'],
                'sku' => $item['sku'],
                'image' => $item['image'],
                'quantity' => round($item['quantity'], 3),
                'total' => round($item['total'], 2),
            ])
            ->sortByDesc('quantity')
            ->take($limit)
            ->values()
            ->toArray();
    }

    /**
     * Detailed product performance for the "Productos más vendidos" report.
     * Simple products and their variants are merged into one row per product so
     * the ranking reads by product, never by SKU. Each row carries its own
     * revenue, cost, profit and margin, and the caller can reorder the ranking
     * by sales, units or profit.
     */
    public function getProductPerformanceReport(string $sort = 'sales', int $limit = 100): array
    {
        $sort = in_array($sort, ['sales', 'quantity', 'profit'], true) ? $sort : 'sales';

        $rows = $this->productItemQuery()
            ->select('transactions_items.itemable_id', 'transactions_items.itemable_type')
            ->selectRaw('SUM(transactions_items.quantity) as quantity')
            ->selectRaw('SUM(transactions_items.line_total) as sales_total')
            ->selectRaw('SUM(COALESCE(direct_product.cost_price, variant_product.cost_price, 0) * transactions_items.quantity) as cost_total')
            ->groupBy('transactions_items.itemable_id', 'transactions_items.itemable_type')
            ->get();

        $directProductIds = $rows->where('itemable_type', Product::class)->pluck('itemable_id');
        $variantIds = $rows->where('itemable_type', ProductAttribute::class)->pluck('itemable_id')->unique();

        $variants = ProductAttribute::query()
            ->whereIn('id', $variantIds)
            ->get(['id', 'product_id'])
            ->keyBy('id');

        $productIds = $directProductIds
            ->merge($variants->pluck('product_id'))
            ->unique();

        $products = Product::query()
            ->with(['category:id,name', 'media'])
            ->whereIn('id', $productIds)
            ->get(['id', 'name', 'sku', 'category_id'])
            ->keyBy('id');

        $merged = [];

        foreach ($rows as $row) {
            $productId = $row->itemable_type === Product::class
                ? $row->itemable_id
                : $variants->get($row->itemable_id)?->product_id;

            $product = $productId ? $products->get($productId) : null;

            if (! $product) {
                continue;
            }

            $merged[$product->id] ??= [
                'id' => (int) $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'category' => $product->category?->name ?? 'Sin categoría',
                'image' => $product->getFirstMediaUrl('product-general-images'),
                'quantity' => 0.0,
                'sales' => 0.0,
                'cost' => 0.0,
            ];

            $merged[$product->id]['quantity'] += (float) $row->quantity;
            $merged[$product->id]['sales'] += (float) $row->sales_total;
            $merged[$product->id]['cost'] += (float) $row->cost_total;
        }

        $totalSales = round(array_sum(array_column($merged, 'sales')), 2);
        $totalCost = round(array_sum(array_column($merged, 'cost')), 2);
        $totalUnits = round(array_sum(array_column($merged, 'quantity')), 3);
        $profit = round($totalSales - $totalCost, 2);
        $margin = $totalSales > 0 ? round(($profit / $totalSales) * 100, 1) : 0;
        $tickets = (int) $this->productItemQuery()->distinct()->count('transactions.id');

        $ranked = collect($merged)
            ->map(function (array $item) use ($totalSales, $totalUnits) {
                $sales = round($item['sales'], 2);
                $itemProfit = round($item['sales'] - $item['cost'], 2);

                return [
                    'id' => $item['id'],
                    'name' => $item['name'],
                    'sku' => $item['sku'],
                    'category' => $item['category'],
                    'image' => $item['image'],
                    'quantity' => round($item['quantity'], 3),
                    'sales' => $sales,
                    'profit' => $itemProfit,
                    'margin' => $sales > 0 ? round(($itemProfit / $sales) * 100, 1) : 0,
                    'sales_share' => $totalSales > 0 ? round(($sales / $totalSales) * 100, 1) : 0,
                    'quantity_share' => $totalUnits > 0 ? round(($item['quantity'] / $totalUnits) * 100, 1) : 0,
                ];
            })
            ->sort(function (array $first, array $second) use ($sort) {
                return ($second[$sort] <=> $first[$sort]) ?: ($second['sales'] <=> $first['sales']);
            })
            ->values();

        return [
            'kpis' => [
                'products' => count($merged),
                'units' => $totalUnits,
                'sales' => $totalSales,
                'profit' => $profit,
                'margin' => $margin,
                'tickets' => $tickets,
            ],
            'rows' => $ranked->take($limit)->values()->toArray(),
            'max' => [
                'sales' => round((float) $ranked->max('sales'), 2),
                'quantity' => round((float) $ranked->max('quantity'), 3),
                'profit' => round((float) $ranked->max('profit'), 2),
            ],
            'sort' => $sort,
        ];
    }

    /**
     * Category participation over the product revenue of the period. The
     * percentage is calculated against every category (not only the top five)
     * so the list always adds up correctly.
     */
    private function getSalesByCategory(int $limit = 5): array
    {
        $rows = $this->productItemQuery()
            ->selectRaw('COALESCE(direct_product.category_id, variant_product.category_id) as category_id')
            ->selectRaw('SUM(transactions_items.line_total) as total')
            ->groupBy(DB::raw('COALESCE(direct_product.category_id, variant_product.category_id)'))
            ->orderByDesc('total')
            ->get();

        $grandTotal = (float) $rows->sum(fn ($row) => (float) $row->total);

        if ($grandTotal <= 0) {
            return [];
        }

        $categoryNames = Category::whereIn('id', $rows->pluck('category_id')->filter()->unique())
            ->pluck('name', 'id');

        return $rows
            ->map(function ($row) use ($grandTotal, $categoryNames) {
                $total = (float) $row->total;

                return [
                    'name' => $row->category_id ? ($categoryNames[$row->category_id] ?? 'Sin categoría') : 'Sin categoría',
                    'total' => round($total, 2),
                    'percentage' => round(($total / $grandTotal) * 100, 1),
                ];
            })
            ->take($limit)
            ->values()
            ->toArray();
    }

    private function getTopCustomers(int $limit = 3): array
    {
        $rows = $this->salesQuery()
            ->whereNotNull('customer_id')
            ->select('customer_id')
            ->selectRaw('COUNT(*) as purchases')
            ->selectRaw('SUM(subtotal - total_discount + total_tax) as sales_total')
            ->groupBy('customer_id')
            ->orderByDesc('sales_total')
            ->limit($limit)
            ->get();

        $names = Customer::whereIn('id', $rows->pluck('customer_id'))->pluck('name', 'id');

        return $rows
            ->map(fn ($row) => [
                'id' => (int) $row->customer_id,
                'name' => $names[$row->customer_id] ?? 'Cliente',
                'purchases' => (int) $row->purchases,
                'total' => round((float) $row->sales_total, 2),
            ])
            ->values()
            ->toArray();
    }

    private function countSalesWithoutCustomer(): int
    {
        return $this->salesQuery()->whereNull('customer_id')->count();
    }

    /**
     * Sales amount by weekday and hour. Only the opening hours of the
     * reference dashboard (8 a.m. to 8 p.m.) are rendered to keep the grid
     * readable on small screens.
     */
    private function getSalesHeatmap(): array
    {
        $hours = range(8, 20);
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';

        $dayExpression = $isSqlite
            ? "(CAST(strftime('%w', created_at) AS INTEGER) + 6) % 7"
            : '((DAYOFWEEK(created_at) + 5) % 7)';

        $hourExpression = $isSqlite
            ? "CAST(strftime('%H', created_at) AS INTEGER)"
            : 'HOUR(created_at)';

        $rows = $this->salesQuery()
            ->selectRaw("{$dayExpression} as day_index")
            ->selectRaw("{$hourExpression} as hour")
            ->selectRaw('SUM(subtotal - total_discount + total_tax) as sales_total')
            ->selectRaw('COUNT(*) as transaction_count')
            ->groupBy('day_index', 'hour')
            ->get();

        $values = array_fill(0, 7, array_fill(0, count($hours), 0.0));
        $counts = array_fill(0, 7, array_fill(0, count($hours), 0));

        $max = 0.0;
        $total = 0.0;

        foreach ($rows as $row) {
            $dayIndex = (int) $row->day_index;
            $hourIndex = array_search((int) $row->hour, $hours, true);

            if ($dayIndex < 0 || $dayIndex > 6 || $hourIndex === false) {
                continue;
            }

            $value = (float) $row->sales_total;
            $values[$dayIndex][$hourIndex] = round($value, 2);
            $counts[$dayIndex][$hourIndex] = (int) $row->transaction_count;
            $max = max($max, $value);
            $total += $value;
        }

        return [
            'days' => ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'],
            'hours' => array_map(fn (int $hour) => $this->hourLabel($hour), $hours),
            'values' => $values,
            'counts' => $counts,
            'max' => round($max, 2),
            'total' => round($total, 2),
        ];
    }

    private function hourLabel(int $hour): string
    {
        $suffix = $hour < 12 ? 'a.m.' : 'p.m.';
        $hourInTwelve = $hour % 12 === 0 ? 12 : $hour % 12;

        return "{$hourInTwelve} {$suffix}";
    }

    private function monthAbbreviation(int $month): string
    {
        return [
            1 => 'ene', 2 => 'feb', 3 => 'mar', 4 => 'abr', 5 => 'may', 6 => 'jun',
            7 => 'jul', 8 => 'ago', 9 => 'sep', 10 => 'oct', 11 => 'nov', 12 => 'dic',
        ][$month] ?? '';
    }
}
