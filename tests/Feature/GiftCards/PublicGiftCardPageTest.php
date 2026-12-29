<?php

namespace Tests\Feature\GiftCards;

use App\Enums\GiftCardStatus;
use App\Enums\TemplateContextType;
use App\Enums\TemplateType;
use App\Models\Branch;
use App\Models\GiftCard;
use App\Models\PrintTemplate;
use App\Services\GiftCards\GiftCardDesignService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PublicGiftCardPageTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create();
        $this->branch->subscription->update(['onboarding_completed_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeCard(array $overrides = []): GiftCard
    {
        return GiftCard::create(array_merge([
            'subscription_id' => $this->branch->subscription_id,
            'branch_id' => $this->branch->id,
            'folio' => GiftCard::generateFolio($this->branch->id),
            'code' => GiftCard::generateCode(),
            'initial_amount' => 500,
            'balance' => 500,
            'currency' => 'MXN',
            'status' => GiftCardStatus::ACTIVE,
            'recipient_name' => 'Ana López',
            'sender_name' => 'Luis Pérez',
            'message' => 'Feliz cumpleaños',
        ], $overrides));
    }

    #[Test]
    public function it_shows_the_card_of_the_link_without_a_session(): void
    {
        $card = $this->makeCard();

        $response = $this->get(route('gift-cards.public.show', $card->code));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('GiftCards/Public/Show')
            ->where('giftCard.code', $card->code)
            ->where('giftCard.folio', $card->folio)
            ->where('giftCard.recipient_name', 'Ana López')
            ->where('giftCard.status.value', 'activa')
            ->where('giftCard.public_url', route('gift-cards.public.show', $card->code))
            ->missing('giftCard.recipient_phone')
            ->missing('giftCard.id'));
    }

    #[Test]
    public function it_paints_the_default_card_design_until_the_business_customizes_it(): void
    {
        $card = $this->makeCard();

        $this->get(route('gift-cards.public.show', $card->code))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('giftCard.design', GiftCardDesignService::DEFAULT_DESIGN));
    }

    #[Test]
    public function it_paints_the_gift_card_design_of_the_business(): void
    {
        PrintTemplate::factory()->create([
            'subscription_id' => $this->branch->subscription_id,
            'name' => 'Tarjeta de regalo de temporada',
            'type' => TemplateType::GIFT_CARD,
            'context_type' => TemplateContextType::GIFT_CARD->value,
            'is_default' => true,
            'content' => [
                'config' => [
                    'from' => '#DB2777',
                    'to' => '#F472B6',
                    'accent' => '#FBCFE8',
                    'ornament' => 'sparkles',
                    'pattern' => 'gift_box',
                ],
                'elements' => [],
            ],
        ]);

        $card = $this->makeCard();

        $this->get(route('gift-cards.public.show', $card->code))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('giftCard.design.from', '#DB2777')
                ->where('giftCard.design.to', '#F472B6')
                ->where('giftCard.design.accent', '#FBCFE8')
                ->where('giftCard.design.ornament', 'sparkles')
                ->where('giftCard.design.pattern', 'gift_box'));
    }

    #[Test]
    public function it_normalizes_the_code_written_in_the_url(): void
    {
        $card = $this->makeCard();

        $typed = strtolower(str_replace('-', '', $card->code));

        $this->get(url('/gift-cards/' . $typed))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('GiftCards/Public/Show')
                ->where('giftCard.code', $card->code));
    }

    #[Test]
    public function it_shows_the_not_found_state_for_an_unknown_code(): void
    {
        $this->get(route('gift-cards.public.show', 'AAAA-BBBB-CCCC-DDDD'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('GiftCards/Public/Show')
                ->where('giftCard', null));
    }

    #[Test]
    public function it_marks_an_expired_card_as_expired(): void
    {
        $card = $this->makeCard(['expires_at' => now()->subDay()]);

        $this->get(route('gift-cards.public.show', $card->code))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('GiftCards/Public/Show')
                ->where('giftCard.status.value', 'vencida'));

        $this->assertSame(GiftCardStatus::EXPIRED, $card->fresh()->status);
    }
}
