<?php

namespace Tests\Feature\Api\V1;

use App\Enums\PlanItemType;
use App\Exports\ProductsExport;
use App\Models\Brand;
use App\Models\Branch;
use App\Models\Category;
use App\Models\GlobalProduct;
use App\Models\PlanItem;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Api\V1\Concerns\BuildsMobileApiContext;
use Tests\TestCase;

/**
 * Covers the mobile product import and export: the counters shown before
 * exporting, the Excel download and the Excel upload into the branch catalog.
 */
class ProductTransferApiTest extends TestCase
{
    use RefreshDatabase;
    use BuildsMobileApiContext;

    /** @var array<int, string> */
    private array $temporaryFiles = [];

    private Category $productCategory;

    private Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMobileApiContext();

        PlanItem::create([
            'key' => 'module_products',
            'type' => PlanItemType::MODULE,
            'name' => 'Productos',
            'monthly_price' => 0,
            'is_active' => true,
        ]);

        $version = $this->subscription->versions()->first();

        SubscriptionItem::create([
            'subscription_version_id' => $version->id,
            'item_key' => 'module_products',
            'item_type' => 'module',
            'name' => 'Productos',
            'quantity' => 1,
            'unit_price' => 0,
        ]);

        foreach (['products.access', 'products.import_export'] as $permission) {
            Permission::firstOrCreate(
                ['name' => $permission, 'guard_name' => 'web'],
                ['module' => 'Productos']
            );
        }

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->productCategory = Category::factory()->create([
            'subscription_id' => $this->subscription->id,
            'type' => 'product',
            'name' => 'Refacciones',
        ]);
        $this->brand = Brand::factory()->create([
            'subscription_id' => $this->subscription->id,
            'name' => 'Bosch',
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    /**
     * Excel file written to a real temp path with the columns of the import
     * template, then uploaded like the app does.
     *
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function uploadableWorkbook(array $rows): UploadedFile
    {
        $workbook = new class($rows) implements FromArray, WithHeadings
        {
            /**
             * @param  array<int, array<int, mixed>>  $rows
             */
            public function __construct(private readonly array $rows) {}

            public function array(): array
            {
                return $this->rows;
            }

            public function headings(): array
            {
                return [
                    'nombre',
                    'sku',
                    'descripcion',
                    'precio_de_venta',
                    'precio_de_compra',
                    'stock_actual',
                    'stock_minimo',
                    'stock_maximo',
                    'categoria',
                    'marca',
                ];
            }
        };

        $path = tempnam(sys_get_temp_dir(), 'products') . '.xlsx';
        file_put_contents($path, Excel::raw($workbook, ExcelFormat::XLSX));
        $this->temporaryFiles[] = $path;

        return new UploadedFile(
            $path,
            'productos.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }

    #[Test]
    public function it_counts_the_own_and_catalog_products_of_the_subscription(): void
    {
        $token = $this->tokenFor($this->ownerUser());

        Product::factory()->withStock($this->branch->id)->create([
            'branch_id' => $this->branch->id,
            'category_id' => $this->productCategory->id,
        ]);

        $globalProduct = GlobalProduct::factory()->create(['category_id' => null]);
        Product::factory()->withStock($this->branch->id)->create([
            'branch_id' => $this->branch->id,
            'global_product_id' => $globalProduct->id,
        ]);

        $foreignBranch = Branch::factory()->create([
            'subscription_id' => Subscription::factory()->create()->id,
        ]);
        Product::factory()->withStock($foreignBranch->id)->create([
            'branch_id' => $foreignBranch->id,
        ]);

        $this->withToken($token)->getJson('/api/v1/products/export-info')
            ->assertOk()
            ->assertExactJson([
                'own_products' => 1,
                'catalog_products' => 1,
            ]);
    }

    #[Test]
    public function it_downloads_the_products_workbook(): void
    {
        Excel::fake();

        $token = $this->tokenFor($this->ownerUser());

        $this->withToken($token)->get('/api/v1/products/export')->assertOk();

        Excel::assertDownloaded('productos.xlsx', fn ($export) => $export instanceof ProductsExport);
    }

    #[Test]
    public function it_imports_the_workbook_rows_with_their_branch_stock(): void
    {
        $token = $this->tokenFor($this->ownerUser());

        $file = $this->uploadableWorkbook([
            ['Filtro premium', 'FIL-100', 'Filtro de aceite', 180.5, 90, 12, 2, 50, 'Refacciones', 'Bosch'],
            ['Bujía estándar', 'BUJ-200', '', 45, 20, 8, '', '', 'Inexistente', 'Marca desconocida'],
            ['', 'SIN-300', 'Sin nombre', 10, 5, 1, 1, 1, '', ''],
        ]);

        $response = $this->withToken($token)->post('/api/v1/products/import', ['file' => $file], [
            'Accept' => 'application/json',
        ]);

        $response->assertOk()
            ->assertJsonPath('imported_count', 2)
            ->assertJsonPath('message', 'Se han importado 2 productos correctamente.');

        $filter = Product::where('branch_id', $this->branch->id)->where('sku', 'FIL-100')->firstOrFail();
        $this->assertSame('Filtro premium', $filter->name);
        $this->assertSame('180.50', (string) $filter->selling_price);
        $this->assertSame('90.00', (string) $filter->cost_price);
        $this->assertSame($this->productCategory->id, $filter->category_id);
        $this->assertSame($this->brand->id, $filter->brand_id);
        $this->assertNull($filter->global_product_id);
        $this->assertNotEmpty($filter->slug);

        $pivot = $filter->branches()->where('branches.id', $this->branch->id)->first()?->pivot;
        $this->assertNotNull($pivot);
        $this->assertSame('12.000', (string) $pivot->current_stock);
        $this->assertSame('2.000', (string) $pivot->min_stock);
        $this->assertSame('50.000', (string) $pivot->max_stock);

        $sparkPlug = Product::where('branch_id', $this->branch->id)->where('sku', 'BUJ-200')->firstOrFail();
        $this->assertNull($sparkPlug->category_id);
        $this->assertNull($sparkPlug->brand_id);
        $this->assertDatabaseMissing('products', ['sku' => 'SIN-300']);
    }

    #[Test]
    public function it_requires_the_import_export_permission_and_a_valid_excel_file(): void
    {
        $employeeToken = $this->tokenFor($this->employeeUser(['products.access']));

        $this->withToken($employeeToken)->getJson('/api/v1/products/export-info')->assertForbidden();
        $this->withToken($employeeToken)->get('/api/v1/products/export')->assertForbidden();
        $this->withToken($employeeToken)->postJson('/api/v1/products/import')->assertForbidden();

        $ownerToken = $this->tokenFor($this->ownerUser());

        $document = $this->notAnImage('productos.pdf');

        $this->withToken($ownerToken)->post('/api/v1/products/import', ['file' => $document], [
            'Accept' => 'application/json',
        ])->assertStatus(422)
            ->assertJsonPath('errors.file.0', 'El archivo debe ser un Excel (.xlsx o .xls).');

        $this->withToken($ownerToken)->postJson('/api/v1/products/import', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.file.0', 'Selecciona un archivo de Excel.');
    }
}
