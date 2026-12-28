<?php

namespace Tests\Feature;

use App\Enums\CustomerBalanceMovementType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\User;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\BankAccount;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Product; 
use App\Models\Payment;
use App\Models\Transaction; 
use App\Models\TransactionItem;
use App\Enums\TransactionStatus;
use App\Enums\TransactionChannel;
use App\Models\SubscriptionVersion;
use App\Models\SubscriptionItem;
use App\Models\PlanItem;
use App\Enums\PlanItemType;
use App\Models\ProductAttribute;
use App\Services\TransactionPaymentService;
use Inertia\Testing\AssertableInertia as Assert;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use App\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PointOfSaleControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Branch $branch;
    private Customer $customer;
    private BankAccount $bankAccount;
    private CashRegisterSession $session;
    private Product $product;

    /**
     * Prepara el entorno para cada prueba.
     */
    protected function setUp(): void
    {
        parent::setUp();

        // 1. Crear datos base
        $this->branch = Branch::factory()->create();
        $this->user = User::factory()->create(['branch_id' => $this->branch->id]);
        $subscription = $this->branch->subscription; 
        
        // 2. Marcar Onboarding como completado
        $subscription->update([
            'onboarding_completed_at' => now()
        ]);

        // 3. Simular una versión de suscripción activa
        SubscriptionVersion::create([
            'subscription_id' => $subscription->id,
            'start_date' => Carbon::yesterday(),  
            'end_date' => Carbon::tomorrow(),      
        ]);

        // 4. Configurar Permisos
        $permission = Permission::create([
            'name' => 'pos.create_sale', 
            'module' => 'pos'
        ]);
        $role = Role::create([
            'name' => 'Vendedor', 
            'branch_id' => $this->branch->id
        ]);
        $role->givePermissionTo($permission);
        $this->user->assignRole($role);

        // 5. Limpiar caché de Spatie
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        
        // 6. Crear cliente
        $this->customer = Customer::factory()->create([
            'branch_id' => $this->branch->id,
            'balance' => 0.00,
            'credit_limit' => 1000.00,
        ]);

        // 7. Crear cuenta bancaria
        $this->bankAccount = BankAccount::factory()->create([
            'subscription_id' => $this->branch->subscription_id,
            'balance' => 5000.00
        ]);
        $this->bankAccount->branches()->attach($this->branch->id);

        // 8. Crear sesión de caja
        $cashRegister = CashRegister::factory()->create(['branch_id' => $this->branch->id]);
        $this->session = CashRegisterSession::factory()->create([
            'cash_register_id' => $cashRegister->id,
            'user_id' => $this->user->id,
            'status' => 'abierta'
        ]);

        // 9. Crear producto y asignarle stock en la tabla PIVOTE
        $this->product = Product::factory()->create([
            'branch_id' => $this->branch->id,
            'selling_price' => 150.00,
            // Eliminado: 'current_stock'
        ]);
        $this->product->branches()->attach($this->branch->id, [
            'current_stock' => 20,
            'reserved_stock' => 0
        ]);

        // 10. Autenticar al usuario
        $this->actingAs($this->user);
    }

    #[Test]
    public function it_renders_the_pos_catalog_with_stock_variants_and_promotions(): void
    {
        // The POS index needs pos.access from a contracted module.
        PlanItem::create([
            'key' => 'module_pos',
            'type' => PlanItemType::MODULE,
            'name' => 'Punto de Venta',
            'monthly_price' => 0,
            'is_active' => true,
        ]);

        SubscriptionItem::create([
            'subscription_version_id' => $this->branch->subscription->currentVersion()->id,
            'item_key' => 'module_pos',
            'item_type' => 'module',
            'name' => 'Punto de Venta',
            'quantity' => 1,
            'unit_price' => 0,
        ]);

        $this->user->roles->first()->givePermissionTo(
            Permission::create(['name' => 'pos.access', 'module' => 'Punto de Venta'])
        );
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        // Product with one variant: 5 in stock, 1 reserved.
        $variantProduct = Product::factory()->create([
            'branch_id' => $this->branch->id,
            'name' => 'Playera básica',
            'selling_price' => 150.00,
        ]);
        $variantProduct->branches()->attach($this->branch->id, [
            'current_stock' => 0,
            'reserved_stock' => 0,
        ]);

        $variant = ProductAttribute::create([
            'product_id' => $variantProduct->id,
            'attributes' => ['Talla' => 'M'],
            'selling_price_modifier' => 15,
            'sku_suffix' => 'M',
        ]);
        $variant->branches()->attach($this->branch->id, [
            'current_stock' => 5,
            'reserved_stock' => 1,
        ]);

        $response = $this->get(route('pos.index', ['search' => 'Playera']));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 1)
                ->where('products.data.0.name', 'Playera básica')
                ->where('products.data.0.selling_price', 150)
                ->where('products.data.0.stock', 4)
                ->where('products.data.0.variant_combinations.0.id', $variant->id)
                ->where('products.data.0.variant_combinations.0.price', 165)
                ->has('categories')
                ->has('activePromotions')
                // The gift card the cashier sells previews the identity of the business.
                ->where('business.name', $this->branch->subscription->commercial_name)
                ->where('business.logo_url', null)
            );
    }

    #[Test]
    public function it_creates_a_cash_sale_successfully(): void
    {
        // --- ARRANGE ---
        $payload = [
            'cash_register_session_id' => $this->session->id,
            'cartItems' => [
                [
                    'id' => $this->product->id,
                    'product_attribute_id' => null,
                    'quantity' => 2,
                    'unit_price' => 150.00,
                    'description' => $this->product->name,
                    'discount' => 0,
                    'discount_reason' => null
                ]
            ],
            'customerId' => $this->customer->id,
            'subtotal' => 300.00,
            'total_discount' => 0,
            'total' => 300.00, 
            'use_balance' => false,
            'payments' => [
                ['amount' => 100.00, 'method' => 'efectivo', 'bank_account_id' => null],
                ['amount' => 200.00, 'method' => 'tarjeta', 'bank_account_id' => $this->bankAccount->id]
            ]
        ];

        // --- ACT ---
        $response = $this->post(route('pos.checkout'), $payload);

        // --- ASSERT ---
        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('pos.index')); 

        $this->assertDatabaseHas('transactions', [
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'subtotal' => 300.00,
            'status' => TransactionStatus::COMPLETED,
            'channel' => TransactionChannel::POS,
        ]);

        $transaction = Transaction::where('customer_id', $this->customer->id)->first();
        
        $this->assertDatabaseHas('transactions_items', [
            'transaction_id' => $transaction->id,
            'itemable_id' => $this->product->id,
            'quantity' => 2,
        ]);

        // Verificar pagos
        $this->assertDatabaseHas('payments', ['transaction_id' => $transaction->id, 'amount' => 100.00, 'payment_method' => 'efectivo']);
        $this->assertDatabaseHas('payments', ['transaction_id' => $transaction->id, 'amount' => 200.00, 'payment_method' => 'tarjeta']);

        // Verificar STOCK en la tabla PIVOTE
        $pivot = DB::table('branch_product')
            ->where('branch_id', $this->branch->id)
            ->where('product_id', $this->product->id)
            ->first();
        $this->assertEquals(18, $pivot->current_stock, 'El stock del producto no se descontó correctamente en la pivote.');

        // Verificar SALDOS
        $this->assertEquals(5200.00, $this->bankAccount->fresh()->balance);
        $this->assertEquals(0.00, $this->customer->fresh()->balance);
    }

    #[Test]
    public function it_creates_a_credit_sale_and_generates_customer_debt(): void
    {
        // --- ARRANGE ---
        $payload = [
            'cash_register_session_id' => $this->session->id,
            'cartItems' => [
                [
                    'id' => $this->product->id,
                    'product_attribute_id' => null,
                    'quantity' => 2,
                    'unit_price' => 150.00,
                    'description' => $this->product->name,
                    'discount' => 0,
                    'discount_reason' => null
                ]
            ],
            'customerId' => $this->customer->id,
            'subtotal' => 300.00,
            'total_discount' => 0,
            'total' => 300.00,
            'use_balance' => false,
            'payments' => [
                ['amount' => 100.00, 'method' => 'efectivo', 'bank_account_id' => null]
            ]
        ];

        // --- ACT ---
        $response = $this->post(route('pos.checkout'), $payload);

        // --- ASSERT ---
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');
        $response->assertRedirect(route('pos.index'));

        $this->assertDatabaseHas('transactions', [
            'customer_id' => $this->customer->id,
            'subtotal' => 300.00,
            'status' => TransactionStatus::PENDING,
        ]);

        $transaction = Transaction::where('customer_id', $this->customer->id)->first();

        // Verificar STOCK descontado en la tabla pivote
        $pivot = DB::table('branch_product')->where('branch_id', $this->branch->id)->where('product_id', $this->product->id)->first();
        $this->assertEquals(18, $pivot->current_stock);

        // Verificar SALDO DEUDOR
        $this->assertEquals(-200.00, $this->customer->fresh()->balance);
        $this->assertDatabaseHas('customer_balance_movements', [
            'customer_id' => $this->customer->id,
            'transaction_id' => $transaction->id,
            'type' => CustomerBalanceMovementType::CREDIT_SALE,
            'amount' => -200.00 
        ]);
    }

    #[Test]
    public function it_creates_a_sale_using_customer_balance(): void
    {
        // --- ARRANGE ---
        $this->customer->update(['balance' => 100.00]);

        $payload = [
            'cash_register_session_id' => $this->session->id,
            'cartItems' => [
                [
                    'id' => $this->product->id,
                    'product_attribute_id' => null,
                    'quantity' => 2,
                    'unit_price' => 150.00,
                    'description' => $this->product->name,
                    'discount' => 0,
                    'discount_reason' => null
                ]
            ],
            'customerId' => $this->customer->id,
            'subtotal' => 300.00,
            'total_discount' => 0,
            'total' => 300.00,
            'use_balance' => true, 
            'payments' => [
                ['amount' => 200.00, 'method' => 'efectivo', 'bank_account_id' => null]
            ]
        ];

        // --- ACT ---
        $response = $this->post(route('pos.checkout'), $payload);

        // --- ASSERT ---
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('transactions', [
            'customer_id' => $this->customer->id,
            'subtotal' => 300.00,
            'status' => TransactionStatus::COMPLETED, 
        ]);

        $transaction = Transaction::where('customer_id', $this->customer->id)->first();

        // Verificar STOCK en la tabla pivote
        $pivot = DB::table('branch_product')->where('branch_id', $this->branch->id)->where('product_id', $this->product->id)->first();
        $this->assertEquals(18, $pivot->current_stock);

        // Verificar SALDO A FAVOR CONSUMIDO
        $this->assertEquals(0.00, $this->customer->fresh()->balance);

        $this->assertDatabaseHas('customer_balance_movements', [
            'customer_id' => $this->customer->id,
            'transaction_id' => $transaction->id,
            'type' => CustomerBalanceMovementType::CREDIT_USAGE,
            'amount' => -100.00 
        ]);
    }

    #[Test]
    public function it_creates_a_layaway_sale_and_reserves_stock(): void
    {
        // --- ARRANGE ---
        $payload = [
            'cash_register_session_id' => $this->session->id,
            'cartItems' => [
                [
                    'id' => $this->product->id,
                    'product_attribute_id' => null,
                    'quantity' => 2,
                    'unit_price' => 150.00,
                    'description' => $this->product->name,
                    'discount' => 0,
                    'discount_reason' => null
                ]
            ],
            'customerId' => $this->customer->id,
            'subtotal' => 300.00,
            'total_discount' => 0,
            'total' => 300.00,
            'use_balance' => false,
            'payments' => [
                ['amount' => 50.00, 'method' => 'efectivo', 'bank_account_id' => null]
            ],
            'layaway_expiration_date' => Carbon::now()->addDays(30)->toDateString() 
        ];

        // --- ACT ---
        $response = $this->post(route('pos.layaway'), $payload);

        // --- ASSERT ---
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('transactions', [
            'customer_id' => $this->customer->id,
            'subtotal' => 300.00,
            'status' => TransactionStatus::ON_LAYAWAY, 
        ]);

        $transaction = Transaction::where('customer_id', $this->customer->id)->first();

        // Verificar RESERVA DE STOCK en la tabla pivote
        $pivot = DB::table('branch_product')->where('branch_id', $this->branch->id)->where('product_id', $this->product->id)->first();
        $this->assertEquals(20, $pivot->current_stock, 'El stock actual (físico) no debió alterarse aún.');
        $this->assertEquals(2, $pivot->reserved_stock, 'El stock reservado no se incrementó.');

        // Verificar DEUDA DE APARTADO
        $this->assertEquals(-250.00, $this->customer->fresh()->balance);
        $this->assertDatabaseHas('customer_balance_movements', [
            'customer_id' => $this->customer->id,
            'transaction_id' => $transaction->id,
            'type' => CustomerBalanceMovementType::LAYAWAY_DEBT, 
            'amount' => -250.00 
        ]);
    }

    // --- NUEVAS PRUEBAS AÑADIDAS PARA COBERTURA AL 100% ---

    #[Test]
    public function it_validates_required_fields_when_creating_a_sale(): void
    {
        // Enviamos un payload vacío
        $response = $this->post(route('pos.checkout'), []);

        // El controlador debe rechazar y devolver los errores de validación de los campos requeridos
        $response->assertSessionHasErrors([
            'cash_register_session_id',
            'cartItems',
            'subtotal',
            'total',
            'use_balance'
        ]);
    }

    #[Test]
    public function it_handles_exceptions_thrown_by_the_payment_service_on_checkout(): void
    {
        // 1. Payload válido base
        $payload = [
            'cash_register_session_id' => $this->session->id,
            'cartItems' => [
                [
                    'id' => $this->product->id,
                    'quantity' => 1,
                    'unit_price' => 150.00,
                    'description' => $this->product->name,
                    'discount' => 0,
                ]
            ],
            'customerId' => $this->customer->id,
            'subtotal' => 150.00,
            'total' => 150.00,
            'use_balance' => false,
            'payments' => []
        ];

        // 2. Mockear el Servicio para forzar excepción
        $this->mock(TransactionPaymentService::class, function (MockInterface $mock) {
            $mock->shouldReceive('handleNewSale')
                ->once()
                ->andThrow(new Exception('Error simulado de inventario negativo'));
        });

        // 3. Ejecutar
        $response = $this->post(route('pos.checkout'), $payload);

        // 4. Assert de la redirección con mensaje atrapado en el catch
        $response->assertRedirect();
        $response->assertSessionHas('error', 'Error al procesar la venta: Error simulado de inventario negativo');
    }

    /**
     * Customer snapshot for the cart popover: the pending money of layaways and
     * counter orders, not the sale totals.
     */
    #[Test]
    public function it_summarizes_the_open_work_of_a_customer_for_the_pos_popover(): void
    {
        $this->grantPosAccess();

        // Apartado de 900 con 200 abonados y vencimiento en diez días.
        $layaway = Transaction::factory()->create([
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'cash_register_session_id' => $this->session->id,
            'status' => TransactionStatus::ON_LAYAWAY,
            'subtotal' => 900.00,
            'total_discount' => 0.00,
            'total_tax' => 0.00,
            'shipping_cost' => 0,
            'layaway_expiration_date' => Carbon::now()->addDays(10)->toDateString(),
        ]);
        Payment::factory()->create([
            'transaction_id' => $layaway->id,
            'amount' => 200.00,
        ]);

        // Pedido de mostrador en camino: 500 total, 100 cobrados.
        $counterOrder = Transaction::factory()->create([
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'cash_register_session_id' => $this->session->id,
            'status' => TransactionStatus::TO_DELIVER,
            'subtotal' => 500.00,
            'total_discount' => 0.00,
            'total_tax' => 0.00,
            'shipping_cost' => 0,
            'delivery_date' => Carbon::now()->addDay(),
        ]);
        Payment::factory()->create([
            'transaction_id' => $counterOrder->id,
            'amount' => 100.00,
        ]);

        // A sale paid at the counter is neither a layaway nor an open order.
        Transaction::factory()->create([
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'cash_register_session_id' => $this->session->id,
            'status' => TransactionStatus::COMPLETED,
            'subtotal' => 800.00,
            'total_discount' => 0.00,
            'total_tax' => 0.00,
        ]);

        $response = $this->getJson(route('pos.customers.summary', $this->customer->id));

        $response->assertOk();

        $this->assertSame($this->customer->id, $response->json('id'));
        $this->assertEqualsWithDelta(0.00, (float) $response->json('balance'), 0.001);
        $this->assertEqualsWithDelta(1000.00, (float) $response->json('available_credit'), 0.001);

        $this->assertSame(1, $response->json('layaways.count'));
        $this->assertEqualsWithDelta(700.00, (float) $response->json('layaways.pending_amount'), 0.001);
        $this->assertSame(
            Carbon::now()->addDays(10)->toDateString(),
            $response->json('layaways.next_expiration_date')
        );

        $this->assertSame(1, $response->json('counter_orders.count'));
        $this->assertEqualsWithDelta(400.00, (float) $response->json('counter_orders.pending_amount'), 0.001);
    }

    /**
     * A cashier only reads the customers of its own branch, even when both
     * branches belong to the same subscription.
     */
    #[Test]
    public function it_hides_the_summary_of_a_customer_from_another_branch(): void
    {
        $this->grantPosAccess();

        $siblingBranch = Branch::factory()->create([
            'subscription_id' => $this->branch->subscription_id,
        ]);
        $foreignCustomer = Customer::factory()->create(['branch_id' => $siblingBranch->id]);

        $this->getJson(route('pos.customers.summary', $foreignCustomer->id))->assertNotFound();
    }

    /**
     * A paid counter order is still work: paying settles the money, it does not
     * hand the goods over, so the board keeps listing it until it is delivered. A
     * sale paid at the counter carries no delivery status and never lands there.
     */
    #[Test]
    public function it_lists_a_paid_counter_order_until_it_is_handed_over(): void
    {
        $this->grantPosAccess();

        $paidOrder = Transaction::factory()->create([
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'cash_register_session_id' => $this->session->id,
            // The money was collected at the counter, so the sale is completed.
            'status' => TransactionStatus::COMPLETED,
            'delivery_status' => 'pending',
            'subtotal' => 300.00,
            'total_discount' => 0.00,
            'total_tax' => 0.00,
            'shipping_cost' => 0,
            'delivery_date' => Carbon::now()->addDay(),
        ]);
        Payment::factory()->create([
            'transaction_id' => $paidOrder->id,
            'amount' => 300.00,
        ]);

        // A plain sale paid at the counter: nothing to deliver, nothing pending.
        Transaction::factory()->create([
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'cash_register_session_id' => $this->session->id,
            'status' => TransactionStatus::COMPLETED,
            'delivery_status' => null,
            'subtotal' => 800.00,
            'total_discount' => 0.00,
            'total_tax' => 0.00,
        ]);

        $response = $this->getJson(route('pos.counter-orders'));

        $response->assertOk();
        $response->assertJsonCount(1, 'orders');
        $response->assertJsonPath('orders.0.id', $paidOrder->id);
        $response->assertJsonPath('orders.0.is_paid', true);
        $response->assertJsonPath('orders.0.can_deliver', true);
        $response->assertJsonPath('tab_counts.orders', 1);
    }

    /**
     * Delivering a paid order closes the sale and takes the stock it was holding
     * out of the branch, so the reservation never stays behind.
     */
    #[Test]
    public function it_delivers_a_paid_counter_order_and_takes_the_reserved_stock_out(): void
    {
        $this->grantPosAccess();

        $order = Transaction::factory()->create([
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'cash_register_session_id' => $this->session->id,
            'status' => TransactionStatus::TO_DELIVER,
            'delivery_status' => 'pending',
            'subtotal' => 300.00,
            'total_discount' => 0.00,
            'total_tax' => 0.00,
            'shipping_cost' => 0,
            'delivery_date' => Carbon::now()->addDay(),
        ]);
        Payment::factory()->create([
            'transaction_id' => $order->id,
            'amount' => 300.00,
        ]);
        TransactionItem::create([
            'transaction_id' => $order->id,
            'itemable_id' => $this->product->id,
            'itemable_type' => Product::class,
            'description' => $this->product->name,
            'quantity' => 2,
            'unit_price' => 150.00,
            'line_total' => 300.00,
        ]);

        // The order created the reservation when it was placed.
        DB::table('branch_product')
            ->where('branch_id', $this->branch->id)
            ->where('product_id', $this->product->id)
            ->update(['reserved_stock' => 2]);

        $response = $this->putJson(route('pos.counter-orders.deliver', $order->id));

        $response->assertOk();
        $response->assertJsonPath('message', "Pedido #{$order->folio} marcado como entregado.");

        $order->refresh();
        $this->assertSame(TransactionStatus::COMPLETED, $order->status);
        $this->assertSame('delivered', $order->delivery_status);

        $pivot = DB::table('branch_product')
            ->where('branch_id', $this->branch->id)
            ->where('product_id', $this->product->id)
            ->first();
        $this->assertEquals(18, $pivot->current_stock, 'Los productos entregados deben salir del inventario.');
        $this->assertEquals(0, $pivot->reserved_stock, 'La reserva debe quedar liberada.');
    }

    /**
     * Money first: an order that still owes money is not handed over.
     */
    #[Test]
    public function it_rejects_delivering_a_counter_order_that_still_owes_money(): void
    {
        $this->grantPosAccess();

        $order = Transaction::factory()->create([
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'cash_register_session_id' => $this->session->id,
            'status' => TransactionStatus::TO_DELIVER,
            'delivery_status' => 'pending',
            'subtotal' => 300.00,
            'total_discount' => 0.00,
            'total_tax' => 0.00,
            'shipping_cost' => 0,
            'delivery_date' => Carbon::now()->addDay(),
        ]);
        Payment::factory()->create([
            'transaction_id' => $order->id,
            'amount' => 100.00,
        ]);

        $response = $this->putJson(route('pos.counter-orders.deliver', $order->id));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('status');

        $order->refresh();
        $this->assertSame(TransactionStatus::TO_DELIVER, $order->status);
        $this->assertSame('pending', $order->delivery_status);
    }

    /**
     * The board of a branch only moves its own orders.
     */
    #[Test]
    public function it_rejects_delivering_an_order_of_another_branch(): void
    {
        $this->grantPosAccess();

        $siblingBranch = Branch::factory()->create([
            'subscription_id' => $this->branch->subscription_id,
        ]);
        $foreignOrder = Transaction::factory()->create([
            'branch_id' => $siblingBranch->id,
            'status' => TransactionStatus::TO_DELIVER,
            'delivery_status' => 'pending',
            'subtotal' => 300.00,
            'total_discount' => 0.00,
            'total_tax' => 0.00,
            'shipping_cost' => 0,
            'delivery_date' => Carbon::now()->addDay(),
        ]);
        Payment::factory()->create([
            'transaction_id' => $foreignOrder->id,
            'amount' => 300.00,
        ]);

        $this->putJson(route('pos.counter-orders.deliver', $foreignOrder->id))->assertForbidden();

        $this->assertSame(TransactionStatus::TO_DELIVER, $foreignOrder->fresh()->status);
    }

    /**
     * Opening the selector without typing is not an empty answer: it lists the
     * customers with the most sales on record, most frequent first and capped
     * at five, so the cashier has the regulars at hand.
     */
    #[Test]
    public function it_lists_the_five_customers_with_the_most_sales_when_the_search_is_empty(): void
    {
        $this->grantPosAccess();

        // Sales per customer, in the expected ranking order: the first one
        // leads, the next one follows and the rest tie at a single sale.
        $salesPerCustomer = [4, 2, 1, 1, 1, 1, 0];

        $customers = collect($salesPerCustomer)->map(fn (int $sales, int $index) => Customer::factory()->create([
            'branch_id' => $this->branch->id,
            'name' => 'Cliente ' . ($index + 1),
        ]));

        $customers->each(function (Customer $customer, int $index) use ($salesPerCustomer) {
            Transaction::factory()->count($salesPerCustomer[$index])->create([
                'customer_id' => $customer->id,
                'branch_id' => $this->branch->id,
                'user_id' => $this->user->id,
                'cash_register_session_id' => $this->session->id,
                'status' => TransactionStatus::COMPLETED,
                'subtotal' => 100.00,
                'total_discount' => 0.00,
                'total_tax' => 0.00,
                'shipping_cost' => 0,
            ]);
        });

        // A cancelled ticket is not a sale anymore, so it never promotes anyone.
        Transaction::factory()->create([
            'customer_id' => $customers[6]->id,
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'cash_register_session_id' => $this->session->id,
            'status' => TransactionStatus::CANCELLED,
            'subtotal' => 100.00,
            'total_discount' => 0.00,
            'total_tax' => 0.00,
            'shipping_cost' => 0,
        ]);

        $response = $this->getJson(route('pos.customers.search'));

        $response->assertOk()->assertJsonCount(5);

        $this->assertSame(
            $customers->take(5)->pluck('id')->all(),
            array_column($response->json(), 'id'),
        );
        $this->assertSame([4, 2, 1, 1, 1], array_column($response->json(), 'sales_count'));
    }




    /**
     * The POS module has to be contracted by the subscription and granted to
     * the role: `pos.access` guards every read endpoint of the controller.
     */
    private function grantPosAccess(): void
    {
        PlanItem::create([
            'key' => 'module_pos',
            'type' => PlanItemType::MODULE,
            'name' => 'Punto de Venta',
            'monthly_price' => 0,
            'is_active' => true,
        ]);

        SubscriptionItem::create([
            'subscription_version_id' => $this->branch->subscription->currentVersion()->id,
            'item_key' => 'module_pos',
            'item_type' => 'module',
            'name' => 'Punto de Venta',
            'quantity' => 1,
            'unit_price' => 0,
        ]);

        $this->user->roles->first()->givePermissionTo(
            Permission::create(['name' => 'pos.access', 'module' => 'Punto de Venta'])
        );

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}