<?php

namespace App\Exports;

use App\Services\FinancialReports\SalesInsightsService;
use Carbon\CarbonInterface;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TopProductsExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithStyles, WithTitle
{
    public function __construct(
        private readonly int $branchId,
        private readonly CarbonInterface $startDate,
        private readonly CarbonInterface $endDate,
        private readonly string $sort = 'sales',
    ) {}

    public function title(): string
    {
        return 'Productos más vendidos';
    }

    public function array(): array
    {
        $report = (new SalesInsightsService($this->branchId, $this->startDate, $this->endDate))
            ->getProductPerformanceReport($this->sort, 5000);

        $kpis = $report['kpis'];

        $rows = [
            ['Productos más vendidos'],
            ['Periodo', $this->startDate->format('d/m/Y').' al '.$this->endDate->format('d/m/Y')],
            [],
            ['Productos vendidos', $kpis['products']],
            ['Unidades vendidas', $kpis['units']],
            ['Ventas', $kpis['sales']],
            ['Ganancia', $kpis['profit']],
            ['Margen', $kpis['margin'].' %'],
            [],
            ['#', 'Producto', 'Categoría', 'Unidades vendidas', 'Ventas', 'Ganancia', 'Margen'],
        ];

        foreach ($report['rows'] as $index => $row) {
            $rows[] = [
                $index + 1,
                $row['name'],
                $row['category'],
                $row['quantity'],
                $row['sales'],
                $row['profit'],
                $row['margin'] / 100,
            ];
        }

        if ($report['rows'] === []) {
            $rows[] = ['', 'No hay productos vendidos en el periodo seleccionado.'];
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->mergeCells('A1:G1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A4:B8')->getFont()->setBold(true);
        $sheet->getStyle('A10:G10')->getFont()->setBold(true);
        $sheet->getStyle('A10:G10')->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()
            ->setARGB('FFEDEDED');

        return [];
    }

    public function columnFormats(): array
    {
        return [
            'E' => NumberFormat::FORMAT_CURRENCY_USD_SIMPLE,
            'F' => NumberFormat::FORMAT_CURRENCY_USD_SIMPLE,
            'G' => NumberFormat::FORMAT_PERCENTAGE_00,
        ];
    }
}
