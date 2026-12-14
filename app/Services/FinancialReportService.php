<?php

namespace App\Services;

use App\Enums\ExpenseStatus;
use App\Enums\PaymentStatus;
use App\Enums\TransactionStatus;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Transaction;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

class FinancialReportService
{
    protected $branchId;
    protected $startDate;
    protected $endDate;
    protected ?array $previousPeriod;

    public function __construct(int $branchId, Carbon $startDate, Carbon $endDate, ?array $previousPeriod = null)
    {
        $this->branchId = $branchId;
        $this->startDate = $startDate->copy()->startOfDay();
        $this->endDate = $endDate->copy()->endOfDay();
        $this->previousPeriod = $previousPeriod;
    }

    public function generateReportData(): array
    {
        $periods = $this->getComparisonPeriods();

        return [
            'kpis' => $this->getKpis($periods),
            'chartData' => $this->getChartData(),
            'hourlySales' => $this->getHourlySalesSummary(),
            'paymentMethods' => $this->getPaymentMethodsDistribution(),
            'salesByChannel' => $this->getSalesByChannel(),
            'expensesByCategory' => $this->getExpensesByCategory(),
            'expensesByMethod' => $this->getExpensesByOriginAndMethod(),
            'bankAccounts' => $this->getBankAccounts(),
            'filters' => ['startDate' => $this->startDate->toDateString(), 'endDate' => $this->endDate->toDateString()]
        ];
    }

    /**
     * Hourly sales distribution for the current date range.
     * Only computed when the range is a single day; returns empty array otherwise.
     * Returns compact {hour, total_sales, transaction_count} for LLM consumption.
     */
    private function getHourlySalesSummary(): array
    {
        if (! $this->startDate->isSameDay($this->endDate)) {
            return [];
        }

        return Transaction::where('branch_id', $this->branchId)
            ->whereBetween('created_at', [$this->startDate, $this->endDate])
            ->whereNotIn('status', [TransactionStatus::CANCELLED, TransactionStatus::REFUNDED, TransactionStatus::CHANGED])
            ->select(
                DB::raw($this->portableDateFormat('created_at', '%k') . ' as hour'),
                DB::raw('SUM(subtotal - total_discount + total_tax) as total_sales'),
                DB::raw('COUNT(*) as transaction_count')
            )
            ->groupBy('hour')
            ->orderBy('hour')
            ->get()
            ->map(fn ($row) => [
                'hour'              => (int) $row->hour,
                'total_sales'       => (float) $row->total_sales,
                'transaction_count' => (int) $row->transaction_count,
            ])
            ->toArray();
    }

    private function getKpis(array $periods): array
    {
        // Totales del periodo actual
        $currentSales = $this->queryTotal(Transaction::class, 'created_at', $periods['current']);
        $currentPayments = $this->queryTotal(Payment::class, 'payment_date', $periods['current']);
        $currentExpenses = $this->queryTotal(Expense::class, 'expense_date', $periods['current']);
        $currentInternalExpenses = $this->queryTotal(Expense::class, 'expense_date', $periods['current'], ['is_external' => false]);

        // Totales del periodo anterior
        $previousSales = $this->queryTotal(Transaction::class, 'created_at', $periods['previous']);
        $previousPayments = $this->queryTotal(Payment::class, 'payment_date', $periods['previous']);
        $previousExpenses = $this->queryTotal(Expense::class, 'expense_date', $periods['previous']);
        $previousInternalExpenses = $this->queryTotal(Expense::class, 'expense_date', $periods['previous'], ['is_external' => false]);

        // Flujo de Dinero Neto (negocio): pagos - gastos internos
        $currentProfit = $currentPayments - $currentInternalExpenses;
        $previousProfit = $previousPayments - $previousInternalExpenses;

        // Flujo de Dinero Neto (total): pagos - todos los gastos (incluyendo externos)
        $currentProfitAll = $currentPayments - $currentExpenses;
        $previousProfitAll = $previousPayments - $previousExpenses;

        return [
            'sales' => $this->calculateKpiMetric($currentSales, $previousSales),
            'payments' => $this->calculateKpiMetric($currentPayments, $previousPayments),
            'expenses' => $this->calculateKpiMetric($currentInternalExpenses, $previousInternalExpenses),
            'externalExpenses' => [
                'current' => $currentExpenses - $currentInternalExpenses,
                'previous' => $previousExpenses - $previousInternalExpenses,
            ],
            'profit' => $this->calculateKpiMetric($currentProfit, $previousProfit),
            'profitAll' => [
                'current' => $currentProfitAll,
                'previous' => $previousProfitAll,
            ],
        ];
    }

    private function getChartData(): array
    {
        $diffInDays = $this->startDate->diffInDays($this->endDate);

        $labels = [];
        $sqlDateFormat = '';

        if ($this->startDate->isSameDay($this->endDate)) { // Por Hora
            $labels = collect(range(5, 23))->concat(range(0, 4))->map(fn($h) => Carbon::now()->startOfDay()->hour($h)->format('g A'));
            $sqlDateFormat = '%k';
        } elseif ($diffInDays <= 7) { // Por Día de la semana
            $labels = collect(['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo']);
            $sqlDateFormat = '%w';
        } elseif ($diffInDays <= 31) { // Por Semana del mes
            $period = CarbonPeriod::create($this->startDate, '1 week', $this->endDate);
            foreach ($period as $date) {
                $startOfWeek = $date->copy()->startOfWeek(Carbon::MONDAY);
                $endOfWeek = $date->copy()->endOfWeek(Carbon::SUNDAY);

                $labelStart = $startOfWeek->isBefore($this->startDate) ? $this->startDate : $startOfWeek;
                $labelEnd = $endOfWeek->isAfter($this->endDate) ? $this->endDate : $endOfWeek;

                $labels[] = "Sem " . $labelStart->format('W') . " (" . $labelStart->format('d') . ' - ' . $labelEnd->format('d M') . ")";
            }
            $sqlDateFormat = '%v'; // Semana del año (Lunes como primer día)
        } else { // Por Mes
            $labels = collect(range(1, 12))->map(fn($m) => Carbon::create(null, $m)->month($m)->isoFormat('MMM'));
            $sqlDateFormat = '%c';
        }

        $sales = $this->queryChartPoints(Transaction::class, 'created_at', $sqlDateFormat, $labels);
        $payments = $this->queryChartPoints(Payment::class, 'payment_date', $sqlDateFormat, $labels);
        $expenses = $this->queryChartPoints(Expense::class, 'expense_date', $sqlDateFormat, $labels);

        return ['labels' => $labels, 'sales' => $sales, 'payments' => $payments, 'expenses' => $expenses];
    }

    private function getPaymentMethodsDistribution()
    {
        // Filtramos también los pagos de transacciones canceladas, reembolsadas o cambiadas.
        $payments = Payment::where('status', 'completado')
            ->whereHas('transaction', fn($q) => $q->where('branch_id', $this->branchId)
                ->whereNotIn('status', [TransactionStatus::CANCELLED, TransactionStatus::REFUNDED, TransactionStatus::CHANGED]))
            ->whereBetween('payment_date', [$this->startDate, $this->endDate])
            ->groupBy('payment_method')
            ->select('payment_method', DB::raw('SUM(amount) as total'))
            ->get();

        $totalPayments = $payments->sum('total');

        if ($totalPayments == 0) return [];

        return $payments->map(function ($payment) use ($totalPayments) {
            return [
                'method' => $payment->payment_method->value,
                'total' => $payment->total,
                'percentage' => round(($payment->total / $totalPayments) * 100),
            ];
        });
    }

    private function getSalesByChannel()
    {
        // Filtramos ventas canceladas, reembolsadas o cambiadas.
        $results = Transaction::where('branch_id', $this->branchId)
            ->whereBetween('created_at', [$this->startDate, $this->endDate])
            ->whereNotIn('status', [TransactionStatus::CANCELLED, TransactionStatus::REFUNDED, TransactionStatus::CHANGED])
            ->groupBy('channel')
            ->select(
                'channel',
                DB::raw('SUM(subtotal) as total_subtotal'),
                DB::raw('SUM(total_discount) as total_total_discount'),
                DB::raw('SUM(total_tax) as total_total_tax'),
                DB::raw('COUNT(*) as count')
            )
            ->get();

        return $results->map(function ($channel) {
            $total = ($channel->total_subtotal ?? 0) - ($channel->total_total_discount ?? 0) + ($channel->total_total_tax ?? 0);
            return [
                'channel' => $channel->channel->value,
                'total' => $total,
                'count' => $channel->count,
            ];
        });
    }

    private function getExpensesByCategory()
    {
        return Expense::where('branch_id', $this->branchId)
            ->where('status', ExpenseStatus::PAID)
            ->whereBetween('expense_date', [$this->startDate, $this->endDate])
            ->with('category:id,name')
            ->groupBy('expense_category_id')
            ->select('expense_category_id', DB::raw('SUM(amount) as total'))
            ->get()
            ->map(function ($expense) {
                return [
                    'category_name' => $expense->category->name ?? 'Sin Categoría',
                    'total' => $expense->total,
                ];
            });
    }

    /**
     * Expense totals grouped by money origin and payment method.
     *
     * Computed over the full set of paid expenses for the period (no row
     * limit) so the values always match the KPIs. The expenses modal must
     * not derive its totals from the detailed list because that list is
     * truncated to the latest 1000 rows for performance.
     */
    public function getExpensesByOriginAndMethod(): array
    {
        $rows = Expense::where('branch_id', $this->branchId)
            ->where('status', ExpenseStatus::PAID)
            ->whereBetween('expense_date', [$this->startDate, $this->endDate])
            ->groupBy('is_external', 'payment_method')
            ->select('is_external', 'payment_method', DB::raw('SUM(amount) as total'))
            ->get();

        $internal = [];
        $external = [];

        foreach ($rows as $row) {
            $item = [
                'method' => $row->payment_method?->value ?? 'default',
                'total' => (float) $row->total,
            ];

            if ($row->is_external) {
                $external[] = $item;
            } else {
                $internal[] = $item;
            }
        }

        return [
            'internal' => $internal,
            'external' => $external,
        ];
    }

    /**
     * Detailed payments for the on-screen modal.
     *
     * Includes every completed payment method (including store credit and
     * exchanges) and excludes payments from cancelled, refunded or changed
     * sales so the list can be reconciled with the KPI and method totals.
     */
    public function getDetailedPayments(int $limit = 1000)
    {
        return Payment::query()
            ->join('transactions', 'payments.transaction_id', '=', 'transactions.id')
            ->where('transactions.branch_id', $this->branchId)
            ->whereBetween('payments.payment_date', [$this->startDate, $this->endDate])
            ->where('payments.status', PaymentStatus::COMPLETED->value)
            ->whereNotIn('transactions.status', [TransactionStatus::CANCELLED->value, TransactionStatus::REFUNDED->value, TransactionStatus::CHANGED->value])
            ->select(
                'payments.id',
                'payments.payment_date',
                'payments.payment_method',
                'payments.amount',
                'payments.transaction_id',
                'payments.bank_account_id'
            )
            ->with([
                'transaction:id,folio,customer_id',
                'transaction.customer:id,name',
                'bankAccount:id,account_name,bank_name'
            ])
            ->orderBy('payments.payment_date', 'desc')
            ->limit($limit)
            ->get();
    }

    private function getBankAccounts()
    {
        $subscriptionId = Branch::find($this->branchId)->subscription_id;
        return BankAccount::where('subscription_id', $subscriptionId)->get();
    }

    private function getComparisonPeriods(): array
    {
        if ($this->previousPeriod !== null) {
            return [
                'current' => ['start' => $this->startDate, 'end' => $this->endDate],
                'previous' => $this->previousPeriod,
            ];
        }

        $diffInDays = (int) round($this->startDate->floatDiffInDays($this->endDate->copy()->addSeconds(1)));
        if ($diffInDays < 1) {
            $diffInDays = 1;
        }

        $previousStartDate = $this->startDate->copy()->subDays($diffInDays);
        $previousEndDate = $this->startDate->copy()->subSeconds(1);

        return [
            'current' => ['start' => $this->startDate, 'end' => $this->endDate],
            'previous' => ['start' => $previousStartDate, 'end' => $previousEndDate],
        ];
    }

    private function queryTotal(string $model, string $dateColumn, array $period, array $extraConditions = []): float
    {
        $query = $model::query();

        $sumField = 'amount';
        if ($model === Transaction::class) {
            // CORRECCIÓN: Filtro principal de totales (KPIs)
            $result = $query->where('branch_id', $this->branchId)
                ->whereBetween($dateColumn, [$period['start'], $period['end']])
                ->whereNotIn('status', [TransactionStatus::CANCELLED, TransactionStatus::REFUNDED, TransactionStatus::CHANGED])
                ->select(
                    DB::raw('SUM(subtotal) as total_subtotal'),
                    DB::raw('SUM(total_discount) as total_total_discount'),
                    DB::raw('SUM(total_tax) as total_total_tax')
                )->first();
            return ($result->total_subtotal ?? 0) - ($result->total_total_discount ?? 0) + ($result->total_total_tax ?? 0);
        }

        if ($model === Payment::class) {
            // Aseguramos que los pagos de ventas canceladas, reembolsadas o cambiadas tampoco sumen.
            $query->where('status', 'completado')
                ->whereHas('transaction', fn($q) => $q->where('branch_id', $this->branchId)
                    ->whereNotIn('status', [TransactionStatus::CANCELLED, TransactionStatus::REFUNDED, TransactionStatus::CHANGED]));
        } elseif ($model === Expense::class) {
            $query->where('branch_id', $this->branchId)->where('status', ExpenseStatus::PAID);
        }

        // Aplicar condiciones extra (ej. filtrar gastos internos/externos)
        foreach ($extraConditions as $column => $value) {
            $query->where($column, $value);
        }

        return $query->whereBetween($dateColumn, [$period['start'], $period['end']])->sum($sumField);
    }

    private function calculateKpiMetric(float $current, float $previous): array
    {
        $monetaryChange = $current - $previous;
        $percentageChange = $previous != 0 ? ($monetaryChange / abs($previous)) * 100 : ($current > 0 ? 100 : 0);
        return [
            'current' => $current,
            'previous' => $previous,
            'monetary_change' => $monetaryChange,
            'percentage_change' => round($percentageChange, 2),
        ];
    }

    private function queryChartPoints(string $model, string $dateColumn, string $sqlDateFormat, $labels)
    {
        $query = $model::query();

        if ($model === Transaction::class) {
            // CORRECCIÓN: Filtro para la gráfica de ventas
            $results = $query->where('branch_id', $this->branchId)
                ->whereBetween($dateColumn, [$this->startDate, $this->endDate])
                ->whereNotIn('status', [TransactionStatus::CANCELLED, TransactionStatus::REFUNDED, TransactionStatus::CHANGED])
                ->select(
                    DB::raw($this->portableDateFormat($dateColumn, $sqlDateFormat) . ' as point'),
                    DB::raw('SUM(subtotal) as total_subtotal'),
                    DB::raw('SUM(total_discount) as total_total_discount'),
                    DB::raw('SUM(total_tax) as total_total_tax')
                )
                ->groupBy('point')
                ->get()
                ->keyBy('point');

            $data = [];
            foreach ($labels as $index => $label) {
                $key = $this->getSqlKeyForLabel($sqlDateFormat, $index, $label);
                if (isset($results[$key])) {
                    $result = $results[$key];
                    $data[] = floatval(($result->total_subtotal ?? 0) - ($result->total_total_discount ?? 0) + ($result->total_total_tax ?? 0));
                } else {
                    $data[] = 0;
                }
            }
            return $data;
        } elseif ($model === Payment::class) {
            // CORRECCIÓN: Filtro para la gráfica de pagos
            $query->where('status', 'completado')
                ->whereHas('transaction', fn($q) => $q->where('branch_id', $this->branchId)
                    ->whereNotIn('status', [TransactionStatus::CANCELLED, TransactionStatus::REFUNDED, TransactionStatus::CHANGED]));
        } elseif ($model === Expense::class) {
            $query->where('branch_id', $this->branchId)
                ->where('status', ExpenseStatus::PAID)
                ->where('is_external', false);
        }

        $results = $query->whereBetween($dateColumn, [$this->startDate, $this->endDate])
            ->select(DB::raw($this->portableDateFormat($dateColumn, $sqlDateFormat) . ' as point'), DB::raw('SUM(amount) as total'))
            ->groupBy('point')
            ->pluck('total', 'point');

        $data = [];
        foreach ($labels as $index => $label) {
            $key = $this->getSqlKeyForLabel($sqlDateFormat, $index, $label);
            $data[] = floatval($results[$key] ?? 0);
        }

        return $data;
    }

    /**
     * SQL expression equivalent to MySQL DATE_FORMAT for the formats used by
     * the charts. SQLite (used by the test suite) gets native strftime calls so
     * the report can be exercised without a MySQL server.
     */
    private function portableDateFormat(string $column, string $format): string
    {
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';

        return match ($format) {
            '%k' => $isSqlite ? "CAST(strftime('%H', {$column}) AS INTEGER)" : "HOUR({$column})",
            '%w' => $isSqlite ? "CAST(strftime('%w', {$column}) AS INTEGER)" : "DATE_FORMAT({$column}, '%w')",
            '%v' => $isSqlite ? "strftime('%W', {$column})" : "DATE_FORMAT({$column}, '%v')",
            '%c' => $isSqlite ? "CAST(strftime('%m', {$column}) AS INTEGER)" : "MONTH({$column})",
            '%Y-%m' => $isSqlite ? "strftime('%Y-%m', {$column})" : "DATE_FORMAT({$column}, '%Y-%m')",
            default => "DATE({$column})",
        };
    }

    private function getSqlKeyForLabel(string $sqlFormat, int $index, string $label): string
    {
        switch ($sqlFormat) {
            case '%k':
                $hours = array_merge(range(5, 23), range(0, 4));
                return strval($hours[$index]);
            case '%w':
                $dayMapping = [0 => '1', 1 => '2', 2 => '3', 3 => '4', 4 => '5', 5 => '6', 6 => '0']; // Map index to SQL %w
                return $dayMapping[$index];
            case '%v':
                preg_match('/Sem (\d+)/', $label, $matches);
                return $matches[1] ?? '0';
            case '%c':
                return strval($index + 1);
            default:
                return strval($index);
        }
    }

    /**
     * Monthly revenue trend with month-over-month growth rate.
     * Mirrors the pattern used by ExpenseReportService::trend().
     */
    public function monthlyRevenueTrend(int $branchId, int $months = 6): array
    {
        $start = now()->subMonths($months)->startOfMonth();

        $monthly = Transaction::where('branch_id', $branchId)
            ->where('created_at', '>=', $start)
            ->whereNotIn('status', [TransactionStatus::CANCELLED, TransactionStatus::REFUNDED, TransactionStatus::CHANGED])
            ->select(
                DB::raw($this->portableDateFormat('created_at', '%Y-%m') . ' as month'),
                DB::raw('SUM(subtotal - total_discount + total_tax) as total'),
                DB::raw('COUNT(*) as transaction_count')
            )
            ->groupBy('month')
            ->orderBy('month')
            ->get()
            ->keyBy('month');

        $trend = [];
        $previousTotal = null;

        for ($i = $months - 1; $i >= 0; $i--) {
            $month = now()->subMonths($i)->format('Y-m');
            $total = (float) ($monthly->get($month)?->total ?? 0);
            $count = (int) ($monthly->get($month)?->transaction_count ?? 0);

            $growth = null;
            if ($previousTotal !== null && $previousTotal > 0) {
                $growth = round((($total - $previousTotal) / $previousTotal) * 100, 1);
            }

            $trend[] = [
                'month'             => $month,
                'total'             => $total,
                'transaction_count' => $count,
                'mom_growth_pct'    => $growth,
            ];

            $previousTotal = $total;
        }

        return $trend;
    }
}
