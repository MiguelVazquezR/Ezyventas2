<?php

namespace Tests\Feature\Voice;

use App\Enums\PlanItemType;
use App\Http\Middleware\CheckOnboardingStatus;
use App\Http\Middleware\CheckSubscriptionStatus;
use App\Http\Middleware\EnsureSubscriptionScope;
use App\Models\Branch;
use App\Models\PlanItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\SmartPosSetting;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\SubscriptionVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Server side of the voice product entry: the browser parses the dictation and
 * posts the lines here, the server decides which product of the branch each
 * line means and answers with the POS payload of every candidate.
 *
 * The feature is off by default, so every test of the happy path first turns the
 * business preference on; the gating itself is covered at the bottom.
 */
class VoiceResolveTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            CheckOnboardingStatus::class,
            CheckSubscriptionStatus::class,
            EnsureSubscriptionScope::class,
        ]);

        // Platform support user (id 1 passes every gate): create it first so the
        // tested user is a regular one.
        User::factory()->create();

        $this->branch = $this->makeTenant();
        $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

        Permission::create([
            'name' => 'pos.access',
            'description' => 'Acceder al Punto de Venta',
            'module' => 'Punto de Venta',
            'guard_name' => 'web',
        ]);
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        // The business turned the dictation on: every test below starts from an
        // enabled terminal unless it says otherwise.
        SmartPosSetting::create([
            'subscription_id' => $this->branch->subscription_id,
            'voice_enabled' => true,
        ]);

        $this->actingAs($this->user);
    }

    #[Test]
    public function it_forbids_the_dictation_when_the_business_has_not_enabled_it(): void
    {
        $this->product(['Coca-Cola 600 ml', 'COC-600', 18.50, 12]);

        // No row at all: the default of every tenant is "voice off".
        SmartPosSetting::query()
            ->where('subscription_id', $this->branch->subscription_id)
            ->delete();

        $this->resolve([$this->line('cocas 600', 2)])
            ->assertForbidden()
            ->assertJsonPath('message', 'El dictado por voz no está habilitado para este negocio.');

        // A row exists but the flag is off: same answer.
        SmartPosSetting::create([
            'subscription_id' => $this->branch->subscription_id,
            'voice_enabled' => false,
        ]);

        $this->resolve([$this->line('cocas 600', 2)])->assertForbidden();
    }

    #[Test]
    public function it_resolves_an_unambiguous_line_and_returns_the_pos_payload(): void
    {
        $product = $this->product(['Coca-Cola 600 ml', 'COC-600', 18.50, 12]);

        $response = $this->resolve([$this->line('cocas 600', 2)])->assertOk();

        $response
            ->assertJsonPath('results.0.status', 'auto')
            ->assertJsonPath('results.0.consulta', 'cocas 600')
            ->assertJsonPath('results.0.cantidad', 2)
            ->assertJsonPath('results.0.unidad', null)
            ->assertJsonPath('results.0.requires_variant', false)
            ->assertJsonPath('results.0.product.id', $product->id)
            ->assertJsonPath('results.0.product.name', 'Coca-Cola 600 ml')
            ->assertJsonPath('results.0.options', []);

        // The payload is the POS one, so the cart adds the product without a
        // second request and prices stay in a single place.
        $this->assertArrayHasKey('selling_price', $response->json('results.0.product'));
        $this->assertArrayHasKey('stock', $response->json('results.0.product'));
        $this->assertEqualsWithDelta(0.9, $response->json('results.0.confidence'), 0.0001);
    }

    #[Test]
    public function it_asks_for_a_decision_when_two_products_tie(): void
    {
        $first = $this->product(['Coca-Cola 600 ml', 'COC-600', 18.50, 12]);
        $second = $this->product(['Coca-Cola 600 ml zero', 'COC-600Z', 18.50, 12]);

        $response = $this->resolve([$this->line('cocas 600', 2)])->assertOk();

        $response
            ->assertJsonPath('results.0.status', 'review')
            ->assertJsonCount(2, 'results.0.options')
            // The tie is broken by id, so the answer is always the same.
            ->assertJsonPath('results.0.product.id', $first->id)
            ->assertJsonPath('results.0.options.0.product.id', $first->id)
            ->assertJsonPath('results.0.options.1.product.id', $second->id);
    }

    #[Test]
    public function it_reports_a_missing_product_when_nothing_is_close(): void
    {
        $this->product(['Harina de trigo', 'HAR-001', 32.50, 50]);

        $this->resolve([$this->line('bateria para coche')])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'missing')
            ->assertJsonPath('results.0.product', null)
            ->assertJsonPath('results.0.options', [])
            ->assertJsonPath('results.0.confidence', 0);
    }

    #[Test]
    public function it_accepts_the_sku_as_the_identifier_of_the_product(): void
    {
        $this->product(['Harina de trigo', 'HAR-001', 32.50, 50]);
        $product = $this->product(['Azúcar estándar', 'AZU-002', 28.00, 20]);

        $this->resolve([$this->line('AZU 002')])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'auto')
            ->assertJsonPath('results.0.product.id', $product->id)
            ->assertJsonPath('results.0.confidence', 1);
    }

    #[Test]
    public function it_never_returns_products_of_another_branch(): void
    {
        $local = $this->product(['Coca-Cola 600 ml', 'COC-600', 18.50, 12]);

        $otherBranch = Branch::factory()->create(['subscription_id' => $this->branch->subscription_id]);
        $foreign = Product::factory()->withStock($otherBranch->id, 10)->create([
            'name' => 'Coca-Cola 600 ml',
            'sku' => 'COC-600-OTRA',
            'selling_price' => 18.50,
        ]);

        $this->resolve([$this->line('coca cola 600')])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'auto')
            ->assertJsonPath('results.0.product.id', $local->id)
            ->assertJsonMissing(['id' => $foreign->id]);
    }

    #[Test]
    public function it_sends_a_product_with_variants_to_the_review_panel(): void
    {
        $product = $this->product(['Playera básica', 'PLA-001', 120.00, 10]);
        $variant = $product->productAttributes()->create([
            'attributes' => ['Talla' => 'M'],
            'selling_price_modifier' => 0,
        ]);
        $variant->branches()->attach($this->branch->id, ['current_stock' => 4]);

        $this->resolve([$this->line('playera basica', 2)])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'review')
            ->assertJsonPath('results.0.requires_variant', true)
            ->assertJsonCount(1, 'results.0.options')
            ->assertJsonPath('results.0.options.0.product.id', $product->id)
            ->assertJsonPath('results.0.options.0.product.variant_combinations.0.id', $variant->id);
    }

    #[Test]
    public function it_resolves_several_lines_of_the_same_dictation(): void
    {
        $coke = $this->product(['Coca-Cola 600 ml', 'COC-600', 18.50, 12]);
        $tomato = $this->product(['Jitomate saladet', 'JIT-001', 24.00, 30]);

        $this->resolve([
            $this->line('cocas 600', 2),
            $this->line('jitomate', 1, 'kg'),
        ])
            ->assertOk()
            ->assertJsonCount(2, 'results')
            ->assertJsonPath('results.0.product.id', $coke->id)
            ->assertJsonPath('results.1.product.id', $tomato->id)
            ->assertJsonPath('results.1.unidad', 'kg');
    }

    #[Test]
    public function it_rejects_an_empty_dictation_and_an_unknown_unit(): void
    {
        $this->postJson(route('pos.voice.resolve'), ['lines' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['lines'])
            ->assertJsonPath('message', 'No se recibió ningún producto dictado.');

        $this->resolve([[
            'cantidad' => 1,
            'unidad' => 'costal',
            'consulta' => 'harina',
            'texto' => 'un costal de harina',
        ]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['lines.0.unidad'])
            ->assertJsonPath('message', 'La unidad dictada no es válida.');
    }

    #[Test]
    public function it_requires_the_point_of_sale_permission(): void
    {
        // A user without roles is treated as the owner of the business, so the
        // denied case needs an employee with a role that lacks `pos.access`.
        $role = Role::create(['name' => 'Almacén', 'branch_id' => $this->branch->id]);

        $employee = User::factory()->create(['branch_id' => $this->branch->id]);
        $employee->assignRole($role);

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($employee)
            ->postJson(route('pos.voice.resolve'), ['lines' => [$this->line('coca')]])
            ->assertForbidden();
    }

    /*
    |--------------------------------------------------------------------------
    | HELPERS
    |--------------------------------------------------------------------------
    */

    /**
     * Posts a dictation to the resolve endpoint.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function resolve(array $lines): TestResponse
    {
        return $this->postJson(route('pos.voice.resolve'), ['lines' => $lines]);
    }

    /**
     * One parsed line, exactly as the browser parser produces it.
     *
     * @return array<string, mixed>
     */
    private function line(string $consulta, int|float $cantidad = 1, ?string $unidad = null): array
    {
        return [
            'cantidad' => $cantidad,
            'unidad' => $unidad,
            'consulta' => $consulta,
            'texto' => $consulta,
        ];
    }

    /**
     * Product of the cashier branch with stock.
     *
     * @param  array{0: string, 1: string, 2: float, 3: int}  $definition  name, sku, price, stock
     */
    private function product(array $definition): Product
    {
        [$name, $sku, $price, $stock] = $definition;

        return Product::factory()->withStock($this->branch->id, $stock)->create([
            'name' => $name,
            'sku' => $sku,
            'selling_price' => $price,
        ]);
    }

    /**
     * Branch of a fresh tenant with the Point of Sale module contracted, so the
     * POS routes (`can:pos.access`) are reachable by the owner of the tenant.
     */
    private function makeTenant(): Branch
    {
        $subscription = Subscription::factory()->create();

        SubscriptionVersion::create([
            'subscription_id' => $subscription->id,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
        ]);

        PlanItem::firstOrCreate(
            ['key' => 'module_pos'],
            [
                'type' => PlanItemType::MODULE,
                'name' => 'Punto de Venta',
                'monthly_price' => 0,
                'is_active' => true,
            ],
        );

        SubscriptionItem::create([
            'subscription_version_id' => $subscription->currentVersion()->id,
            'item_key' => 'module_pos',
            'item_type' => 'module',
            'name' => 'Punto de Venta',
            'quantity' => 1,
            'unit_price' => 0,
        ]);

        return Branch::factory()->create(['subscription_id' => $subscription->id]);
    }
}
