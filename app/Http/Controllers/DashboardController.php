<?php

namespace App\Http\Controllers;

use App\Enums\TransactionStatus;
use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\ReleaseNote;
use App\Models\ServiceOrder;
use App\Models\Transaction;
use App\Services\SalesDashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Carbon\Carbon;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = Auth::user();
        $branchId = $user->branch_id;
        $isAdmin = !$user->roles()->exists();
        $stats = [];

        // Subimos versiÃ³n cachÃ© a v9 para invalidar los cÃ¡lculos viejos y aplicar la correcciÃ³n de 15 dÃ­as
        $cacheKey = "dashboard_stats_branch_{$branchId}_v9";

        // --- 1. Ventas y Transacciones ---
        if ($isAdmin || $user->can('transactions.access')) {
            $dashService = app(SalesDashboardService::class);
            $todayData = $dashService->getTodaySales($branchId);

            $stats['today_sales'] = $todayData['total_sales'];

            $stats['yesterday_sales'] = Cache::remember("{$cacheKey}_yesterday", 600, function () use ($branchId) {
                return $this->getSalesTotalForPeriod($branchId, today()->subDay(), today()->subDay());
            });

            $stats['weekly_sales_trend'] = Cache::remember("{$cacheKey}_weekly_trend", 3600, function () use ($branchId) {
                return $this->getWeeklySalesTrend($branchId);
            });

            $stats['expiring_debts_count'] = Transaction::where('branch_id', $branchId)
                ->whereIn('status', [TransactionStatus::ON_LAYAWAY, TransactionStatus::PENDING])
                ->whereNotNull('layaway_expiration_date')
                ->whereDate('layaway_expiration_date', '<=', now()->addDays(3))
                ->count();

            $stats['upcoming_deliveries_count'] = Transaction::where('branch_id', $branchId)
                ->where('status', TransactionStatus::TO_DELIVER)
                ->whereNotNull('delivery_date')
                ->whereDate('delivery_date', '<=', now()->addDays(3))
                ->count();
        }

        // --- 2. Control Financiero ---
        if ($isAdmin || $user->can('financials.manage_cash_registers')) {
            $stats['cash_registers_status'] = CashRegister::where('branch_id', $branchId)
                ->where('is_active', true)
                ->selectRaw("COUNT(CASE WHEN in_use = 1 THEN 1 END) as in_use_count")
                ->selectRaw("COUNT(CASE WHEN in_use = 0 THEN 1 END) as available_count")
                ->first()
                ->toArray();
        }

        // --- 3. Productos e Inventario ---
        // El detalle de inventario vive ahora en el reporte de inventario (FinancialControl/Inventory).

        // --- 4. Servicios ---
        if ($isAdmin || $user->can('services.access_order')) {
            $stats['service_orders_status'] = ServiceOrder::where('branch_id', $branchId)
                ->select('status', DB::raw('count(*) as total'))
                ->groupBy('status')
                ->pluck('total', 'status');
        }

        // --- 5. Clientes ---
        if ($isAdmin || $user->can('customers.access')) {
            $stats['total_customer_debt'] = Cache::remember("{$cacheKey}_debt", 3600, function () use ($branchId) {
                return Customer::where('branch_id', $branchId)
                    ->where('balance', '<', 0)
                    ->sum('balance') * -1;
            });
        }

        // --- Banner activo (release note con is_banner = true, siempre se muestra al entrar al dashboard) ---
        $activeBanner = ReleaseNote::activeBanner()
            ->latest('published_at')
            ->first();

        $bannerData = null;
        if ($activeBanner) {
            $bannerData = [
                'id'              => $activeBanner->id,
                'title'           => $activeBanner->banner_title ?: $activeBanner->title,
                'version'         => $activeBanner->version,
                'excerpt'         => $activeBanner->excerpt,
                'banner_image_url'=> $activeBanner->banner_image_url,
            ];
        }

        return Inertia::render('Dashboard', [
            'stats'        => $stats,
            'activeBanner' => $bannerData,
        ]);
    }

    public function getExpiringLayaways(Request $request)
    {
        $user = Auth::user();

        $debts = Transaction::where('branch_id', $user->branch_id)
            ->whereIn('status', [TransactionStatus::ON_LAYAWAY, TransactionStatus::PENDING])
            ->whereNotNull('layaway_expiration_date')
            ->whereDate('layaway_expiration_date', '<=', now()->addDays(3))
            ->with('customer:id,name,phone')
            ->withSum('payments', 'amount')
            ->orderBy('layaway_expiration_date', 'asc')
            ->get()
            ->map(function ($t) {
                $totalPaid = $t->payments_sum_amount ?? 0;
                $total = (float) $t->total;

                return [
                    'id' => $t->id,
                    'folio' => $t->folio,
                    'type' => $t->status === TransactionStatus::ON_LAYAWAY ? 'apartado' : 'credito',
                    'customer_id' => $t->customer_id,
                    'customer_name' => $t->customer ? $t->customer->name : 'PÃºblico en General',
                    'customer_phone' => $t->customer?->phone,
                    'expiration_date' => $t->layaway_expiration_date->format('Y-m-d'),
                    'days_remaining' => number_format(now()->diffInDays($t->layaway_expiration_date, false), 0),
                    'total_amount' => $total,
                    'pending_amount' => max(0, $total - $totalPaid),
                ];
            });

        return response()->json($debts);
    }

    public function getUpcomingDeliveries(Request $request)
    {
        $user = Auth::user();

        $deliveries = Transaction::where('branch_id', $user->branch_id)
            ->where('status', TransactionStatus::TO_DELIVER)
            ->whereNotNull('delivery_date')
            ->whereDate('delivery_date', '<=', now()->addDays(3))
            ->with('customer:id,name,phone')
            ->orderBy('delivery_date', 'asc')
            ->get()
            ->map(function ($t) {
                $deliveryDate = Carbon::parse($t->delivery_date);
                $clientName = $t->customer ? $t->customer->name : ($t->contact_info['name'] ?? 'Cliente Invitado');
                $clientPhone = $t->customer ? $t->customer->phone : ($t->contact_info['phone'] ?? '-');

                return [
                    'id' => $t->id,
                    'folio' => $t->folio,
                    'customer_name' => $clientName,
                    'customer_phone' => $clientPhone,
                    'delivery_date' => $deliveryDate->format('Y-m-d H:i'),
                    'days_remaining' => number_format(now()->diffInDays($deliveryDate, false), 0),
                    'is_today' => $deliveryDate->isToday(),
                    'shipping_address' => $t->shipping_address,
                    'notes' => Str::limit($t->notes, 30),
                ];
            });

        return response()->json($deliveries);
    }

    private function getSalesTotalForPeriod($branchId, Carbon $start, Carbon $end): float
    {
        return Transaction::where('branch_id', $branchId)
            ->whereBetween('created_at', [$start->startOfDay(), $end->endOfDay()])
            ->whereNotIn('status', [TransactionStatus::CANCELLED, TransactionStatus::CHANGED])
            ->sum(DB::raw('subtotal - total_discount + total_tax'));
    }

    private function getWeeklySalesTrend($branchId): array
    {
        $startOfWeek = now()->startOfWeek(Carbon::MONDAY);
        $endOfWeek = now()->endOfWeek(Carbon::SUNDAY);

        $trendData = Transaction::where('branch_id', $branchId)
            ->whereBetween('created_at', [$startOfWeek, $endOfWeek])
            ->whereNotIn('status', [TransactionStatus::CANCELLED, TransactionStatus::CHANGED])
            ->select(
                DB::raw('DATE(created_at) as date'),
                DB::raw('SUM(subtotal) as total_subtotal'),
                DB::raw('SUM(total_discount) as total_discount'),
                DB::raw('SUM(total_tax) as total_tax')
            )
            ->groupBy('date')
            ->orderBy('date', 'asc')
            ->get()
            ->keyBy('date');

        $weekSales = [];

        for ($i = 0; $i < 7; $i++) {
            $date = $startOfWeek->copy()->addDays($i);
            $dateString = $date->format('Y-m-d');

            $dayData = $trendData->get($dateString);

            $total = 0;
            if ($dayData) {
                $subtotal = $dayData->total_subtotal ?? 0;
                $discount = $dayData->total_discount ?? 0;
                $tax = $dayData->total_tax ?? 0;

                $total = ($subtotal - $discount) + $tax;
            }

            $weekSales[] = [
                'day' => $date->translatedFormat('D'),
                'total' => (float) $total
            ];
        }

        return $weekSales;
    }
}
