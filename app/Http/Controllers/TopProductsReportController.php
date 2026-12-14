<?php

namespace App\Http\Controllers;

use App\Exports\TopProductsExport;
use App\Http\Requests\FinancialReports\ExportTopProductsReportRequest;
use App\Http\Requests\FinancialReports\TopProductsReportRequest;
use App\Services\FinancialReports\FinancialReportScopeService;
use App\Services\FinancialReports\SalesInsightsService;
use Carbon\Carbon;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TopProductsReportController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly FinancialReportScopeService $scopeService,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:financial_reports.access'),
        ];
    }

    public function index(TopProductsReportRequest $request): Response
    {
        $validated = $request->validated();
        $user = Auth::user();

        $branches = $this->scopeService->availableBranches($user);
        $branchId = $this->scopeService->resolveBranchId(
            $validated['branch_id'] ?? null,
            $branches,
            (int) $user->branch_id,
        );

        [$startDate, $endDate, $range] = $this->scopeService->resolvePeriod($validated);

        $report = (new SalesInsightsService($branchId, $startDate, $endDate))
            ->getProductPerformanceReport($validated['sort'] ?? 'sales');

        return Inertia::render('FinancialControl/TopProducts', [
            'report' => $report,
            'branches' => $branches,
            'selectedBranchId' => $branchId,
            'filters' => [
                'startDate' => $startDate->toDateString(),
                'endDate' => $endDate->toDateString(),
                'range' => $range,
            ],
            'canViewProducts' => $user->can('products.see_details'),
        ]);
    }

    public function export(ExportTopProductsReportRequest $request): BinaryFileResponse
    {
        $validated = $request->validated();
        $user = Auth::user();

        $branches = $this->scopeService->availableBranches($user);
        $branchId = $this->scopeService->resolveBranchId(
            $validated['branch_id'] ?? null,
            $branches,
            (int) $user->branch_id,
        );

        $startDate = Carbon::parse($validated['start_date'])->startOfDay();
        $endDate = Carbon::parse($validated['end_date'])->endOfDay();

        $fileName = 'Productos más vendidos '
            .$startDate->format('d-m-Y')
            .' al '
            .$endDate->format('d-m-Y')
            .'.xlsx';

        return Excel::download(
            new TopProductsExport($branchId, $startDate, $endDate, $validated['sort'] ?? 'sales'),
            $fileName,
        );
    }
}
