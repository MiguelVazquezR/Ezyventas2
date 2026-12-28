<?php

namespace Tests\Feature\GiftCards;

use App\Enums\GiftCardStatus;
use App\Enums\PlanItemType;
use App\Enums\TransactionStatus;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\GiftCard;
use App\Models\GiftCardRedemption;
use App\Models\PlanItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\SubscriptionItem;
use App\Models\SubscriptionVersion;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Transactions\TransactionCancellationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RedeemGiftCardTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $user;
    private CashRegisterSession $session;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create();
        $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

        $subscription = $this->branch->subscription;
        $subscription->update(['onboarding_completed_at' => now()]);

        $version = SubscriptionVersion::create([
            'subscription_id' => $subscription->id,
            'start_date' => Carbon::yesterday(),
            'end_date' => Carbon::tomorrow(),
        ]);

        PlanItem::create([
            'key' => 'module_pos',
            'type' => PlanItemType::MODULE,
            'name' => 'Punto de Venta',
            'monthly_price' => 0,
            'is_active' => true,
        ]);

        SubscriptionItem::create([
            'subscription_version_id' => $version->id,
            'item_key' => 'module_pos',
            'item_type' => 'module',
            'name' => 'Punto de Venta',
            'quantity' => 1,
            'unit_price' => 0,
        ]);

        $role = Role::create([
            'name' => 'Cajero',
            'branch_id' => $this->branch->id,
        ]);

        $permissions = collect(['pos.create_sale', 'pos.redeem_gift_cards'])
            ->map(fn (string $name) => Permission::create([
                'name' => $name,
                'module' => 'Punto de Venta',
            ]));

        $role->givePermissionTo($permissions);
        $this->user->assignRole($role);

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        $cashRegister = CashRegister::factory()->create(['branch_id' => $this->branch->id]);
        $this->session = CashRegisterSession::factory()->create([
            'cash_register_id' => $cashRegister->id,
            'user_id' => $this->user->id,
            'status' => 'abierta',
        ]);

        $this->product = Product::factory()->create([
            'branch_id' => $this->branch->id,
            'selling_price' => 100.00,
        ]);
        $this->product->branches()->attach($this->branch->id, [
            'current_stock' => 10,
            'reserved_stock' => 0,
        ]);

        $this->actingAs($this->user);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeCard(array $overrides = []): GiftCard
    {
        return GiftCard::create(array_merge([
            'subscription_id' => $this->branch->subscription_id,
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'folio' => GiftCard::generateFolio($this->branch->id),
            'code' => GiftCard::generateCode(),
            'initial_amount' => 100,
            'balance' => 100,
            'currency' => 'MXN',
            'status' => GiftCardStatus::ACTIVE,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function checkoutPayload(array $overrides = []): array
    {
        return array_merge([
            'cash_register_session_id' => $this->session->id,
            'cartItems' => [
                [
                    'id' => $this->product->id,
                    'product_attribute_id' => null,
                    'quantity' => 1,
                    'unit_price' => 100.00,
                    'description' => $this->product->name,
                    'discount' => 0,
                    'discount_reason' => null,
                ],
            ],
            'customerId' => null,
            'subtotal' => 100.00,
            'total_discount' => 0,
            'total' => 100.00,
            'use_balance' => false,
            'payments' => [],
        ], $overrides);
    }

    #[Test]
    public function it_validates_a_code_the_cashier_typed_without_dashes(): void
    {
        $card = $this->makeCard(['balance' => 80]);

        $response = $this->postJson(route('pos.gift-cards.validate'), [
            'code' => strtolower(str_replace('-', ' ', $card->code)),
        ]);

        $response->assertOk();
        $this->assertSame($card->code, $response->json('gift_card.code'));
        $this->assertSame(80.0, (float) $response->json('gift_card.balance'));
    }

    #[Test]
    public function it_rejects_a_code_of_another_business(): void
    {
        $otherBranch = Branch::factory()->create();
        $otherCard = GiftCard::create([
            'subscription_id' => $otherBranch->subscription_id,
            'branch_id' => $otherBranch->id,
            'folio' => 'TR-001',
            'code' => GiftCard::generateCode(),
            'initial_amount' => 100,
            'balance' => 100,
            'currency' => 'MXN',
            'status' => GiftCardStatus::ACTIVE,
        ]);

        $response = $this->postJson(route('pos.gift-cards.validate'), ['code' => $otherCard->code]);

        $response->assertStatus(422);
        $this->assertSame('No encontramos esa tarjeta de regalo en este negocio.', $response->json('message'));
    }

    #[Test]
    public function it_rejects_an_expired_gift_card(): void
    {
        $card = $this->makeCard(['expires_at' => now()->subDay()]);

        $response = $this->postJson(route('pos.gift-cards.validate'), ['code' => $card->code]);

        $response->assertStatus(422);
        $this->assertStringContainsString('venció', (string) $response->json('message'));
    }

    #[Test]
    public function it_discounts_the_sale_and_depletes_the_card(): void
    {
        $card = $this->makeCard(['initial_amount' => 100, 'balance' => 100]);

        $response = $this->post(route('pos.checkout'), $this->checkoutPayload([
            'gift_card_code' => $card->code,
        ]));

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('pos.index'));

        $transaction = Transaction::firstOrFail();

        $this->assertSame(100.0, (float) $transaction->subtotal);
        $this->assertSame(100.0, (float) $transaction->total_discount);
        $this->assertSame(0.0, (float) $transaction->total);
        $this->assertSame(TransactionStatus::COMPLETED, $transaction->status);

        $card->refresh();
        $this->assertSame(0.0, (float) $card->balance);
        $this->assertSame(GiftCardStatus::DEPLETED, $card->status);
        $this->assertNotNull($card->redeemed_at);

        $redemption = GiftCardRedemption::firstOrFail();
        $this->assertSame($card->id, $redemption->gift_card_id);
        $this->assertSame($transaction->id, $redemption->transaction_id);
        $this->assertSame(100.0, (float) $redemption->amount);
    }

    #[Test]
    public function it_leaves_the_remaining_balance_on_the_card(): void
    {
        $card = $this->makeCard(['initial_amount' => 150, 'balance' => 150]);

        $this->post(route('pos.checkout'), $this->checkoutPayload([
            'gift_card_code' => $card->code,
        ]))->assertSessionHasNoErrors();

        $card->refresh();

        // The sale was 100: the card paid all of it and keeps the rest.
        $this->assertSame(50.0, (float) $card->balance);
        $this->assertSame(GiftCardStatus::ACTIVE, $card->status);
        $this->assertSame(100.0, (float) GiftCardRedemption::firstOrFail()->amount);
    }

    #[Test]
    public function it_returns_the_money_to_the_card_when_the_sale_is_cancelled(): void
    {
        $card = $this->makeCard(['initial_amount' => 100, 'balance' => 100]);

        $this->post(route('pos.checkout'), $this->checkoutPayload([
            'gift_card_code' => $card->code,
        ]))->assertSessionHasNoErrors();

        $transaction = Transaction::firstOrFail();

        app(TransactionCancellationService::class)->cancel($transaction, 'cancel', null, null, $this->user);

        $card->refresh();

        $this->assertSame(100.0, (float) $card->balance);
        $this->assertSame(GiftCardStatus::ACTIVE, $card->status);
        $this->assertSame(0, GiftCardRedemption::count());
        $this->assertSame(TransactionStatus::CANCELLED, $transaction->fresh()->status);
    }

    #[Test]
    public function it_voids_the_card_when_the_sale_that_issued_it_is_cancelled(): void
    {
        $sale = Transaction::create([
            'cash_register_session_id' => $this->session->id,
            'folio' => Transaction::generateFolio($this->branch->id),
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'status' => TransactionStatus::COMPLETED,
            'channel' => 'punto_de_venta',
            'subtotal' => 100,
            'total_discount' => 0,
            'total_tax' => 0,
            'currency' => 'MXN',
            'status_changed_at' => now(),
        ]);

        $card = $this->makeCard(['transaction_id' => $sale->id]);

        app(TransactionCancellationService::class)->cancel($sale, 'cancel', null, null, $this->user);

        $card->refresh();

        $this->assertSame(0.0, (float) $card->balance);
        $this->assertSame(GiftCardStatus::CANCELLED, $card->status);
        $this->assertNotNull($card->cancelled_at);
    }
}
