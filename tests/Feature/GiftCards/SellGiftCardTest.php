<?php

namespace Tests\Feature\GiftCards;

use App\Enums\GiftCardStatus;
use App\Enums\PlanItemType;
use App\Enums\TransactionChannel;
use App\Enums\TransactionStatus;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\GiftCard;
use App\Models\PlanItem;
use App\Models\Role;
use App\Models\SubscriptionItem;
use App\Models\SubscriptionVersion;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SellGiftCardTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $user;
    private CashRegisterSession $session;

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

        // The POS module gates every permission with the modules of the plan.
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

        $permission = Permission::create([
            'name' => 'pos.sell_gift_cards',
            'module' => 'Punto de Venta',
        ]);

        $role = Role::create([
            'name' => 'Cajero',
            'branch_id' => $this->branch->id,
        ]);
        $role->givePermissionTo($permission);
        $this->user->assignRole($role);

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        $cashRegister = CashRegister::factory()->create(['branch_id' => $this->branch->id]);
        $this->session = CashRegisterSession::factory()->create([
            'cash_register_id' => $cashRegister->id,
            'user_id' => $this->user->id,
            'status' => 'abierta',
        ]);

        $this->actingAs($this->user);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'cash_register_session_id' => $this->session->id,
            'amount' => 500,
            'recipient_name' => 'Ana López',
            'recipient_phone' => '5512345678',
            'sender_name' => 'Luis Pérez',
            'message' => 'Feliz cumpleaños',
            'expires_in_months' => 6,
            'payments' => [
                ['amount' => 500, 'method' => 'efectivo', 'notes' => ''],
            ],
        ], $overrides);
    }

    #[Test]
    public function it_sells_a_gift_card_as_its_own_sale_paid_in_cash(): void
    {
        $response = $this->post(route('pos.gift-cards.store'), $this->payload());

        $response->assertRedirect(route('pos.index'));
        $response->assertSessionHas('gift_card');

        $giftCard = GiftCard::firstOrFail();

        $this->assertSame('TR-001', $giftCard->folio);
        $this->assertSame(GiftCardStatus::ACTIVE, $giftCard->status);
        $this->assertSame(500.0, (float) $giftCard->initial_amount);
        $this->assertSame(500.0, (float) $giftCard->balance);
        $this->assertSame('Ana López', $giftCard->recipient_name);
        $this->assertNotNull($giftCard->expires_at);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}(-[A-Z2-9]{4}){3}$/', $giftCard->code);

        $transaction = Transaction::with('items', 'payments')->firstOrFail();

        $this->assertSame($giftCard->transaction_id, $transaction->id);
        $this->assertStringStartsWith('V-', $transaction->folio);
        $this->assertSame(TransactionStatus::COMPLETED, $transaction->status);
        $this->assertSame(TransactionChannel::POS, $transaction->channel);
        $this->assertSame(500.0, (float) $transaction->subtotal);
        $this->assertSame(0.0, (float) $transaction->total_discount);
        $this->assertSame(500.0, (float) $transaction->total);
        $this->assertSame($this->session->id, $transaction->cash_register_session_id);

        // The card is a free concept: no itemable, so no stock is ever touched.
        $item = $transaction->items->first();
        $this->assertNull($item->itemable_id);
        $this->assertNull($item->itemable_type);
        $this->assertStringContainsString($giftCard->folio, $item->description);

        $payment = $transaction->payments->first();
        $this->assertSame(500.0, (float) $payment->amount);
        $this->assertSame('efectivo', $payment->payment_method->value);
        $this->assertSame($this->session->id, $payment->cash_register_session_id);
    }

    #[Test]
    public function the_flashed_payload_carries_the_public_and_whatsapp_links(): void
    {
        $this->post(route('pos.gift-cards.store'), $this->payload());

        $giftCard = GiftCard::firstOrFail();
        $flash = session('gift_card');

        $this->assertSame($giftCard->code, $flash['code']);
        $this->assertSame(route('gift-cards.public.show', $giftCard->code), $flash['public_url']);
        $this->assertStringStartsWith('https://wa.me/525512345678?text=', $flash['whatsapp_url']);
    }

    #[Test]
    public function it_rejects_a_gift_card_paid_with_a_method_other_than_cash(): void
    {
        $response = $this->post(route('pos.gift-cards.store'), $this->payload([
            'payments' => [
                ['amount' => 500, 'method' => 'tarjeta', 'notes' => ''],
            ],
        ]));

        $response->assertSessionHasErrors('payments.0.method');
        $this->assertSame(0, GiftCard::count());
        $this->assertSame(0, Transaction::count());
    }

    #[Test]
    public function it_rejects_an_amount_above_the_maximum(): void
    {
        $response = $this->post(route('pos.gift-cards.store'), $this->payload([
            'amount' => 15000,
            'payments' => [
                ['amount' => 15000, 'method' => 'efectivo', 'notes' => ''],
            ],
        ]));

        $response->assertSessionHasErrors('amount');
        $this->assertSame(0, GiftCard::count());
    }

    #[Test]
    public function the_recipient_phone_is_cleaned_and_must_have_ten_digits(): void
    {
        // Spaces and dashes of a pasted number never reach the database.
        $this->post(route('pos.gift-cards.store'), $this->payload([
            'recipient_phone' => '55 1234-5678',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('5512345678', GiftCard::firstOrFail()->recipient_phone);
    }

    #[Test]
    public function it_rejects_a_recipient_phone_shorter_than_ten_digits(): void
    {
        $response = $this->post(route('pos.gift-cards.store'), $this->payload([
            'recipient_phone' => '551234',
        ]));

        $response->assertSessionHasErrors('recipient_phone');
        $this->assertSame(0, GiftCard::count());
    }

    #[Test]
    public function it_requires_an_open_cash_register_session(): void
    {
        $closedRegister = CashRegister::factory()->create(['branch_id' => $this->branch->id]);
        $closedSession = CashRegisterSession::factory()->create([
            'cash_register_id' => $closedRegister->id,
            'user_id' => $this->user->id,
            'status' => 'cerrada',
        ]);

        $response = $this->post(route('pos.gift-cards.store'), $this->payload([
            'cash_register_session_id' => $closedSession->id,
        ]));

        $response->assertSessionHasErrors('cash_register_session_id');
        $this->assertSame(0, GiftCard::count());
    }

    #[Test]
    public function it_requires_the_permission_to_sell_gift_cards(): void
    {
        // A cashier with a role of their own: a user without roles is the owner
        // of the account and every permission would be granted to them.
        $otherUser = User::factory()->create(['branch_id' => $this->branch->id]);
        $role = Role::create([
            'name' => 'Mostrador',
            'branch_id' => $this->branch->id,
        ]);
        $role->givePermissionTo(Permission::create([
            'name' => 'pos.access',
            'module' => 'Punto de Venta',
        ]));
        $otherUser->assignRole($role);

        $otherRegister = CashRegister::factory()->create(['branch_id' => $this->branch->id]);
        $otherSession = CashRegisterSession::factory()->create([
            'cash_register_id' => $otherRegister->id,
            'user_id' => $otherUser->id,
            'status' => 'abierta',
        ]);

        $response = $this->actingAs($otherUser)->post(route('pos.gift-cards.store'), $this->payload([
            'cash_register_session_id' => $otherSession->id,
        ]));

        $response->assertForbidden();
        $this->assertSame(0, GiftCard::count());
    }
}
