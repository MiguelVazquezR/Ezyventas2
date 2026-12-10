<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\SubscriptionVersion;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\PlanItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Leaving the onboarding must land on the dashboard with a one-shot payload:
 * the dashboard turns it into the welcome animation (confetti plus a thank-you
 * message) that is played once, before the panel is usable.
 */
class OnboardingWelcomeCelebrationTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->branch = Branch::factory()->create();
        $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

        SubscriptionVersion::create([
            'subscription_id' => $this->branch->subscription_id,
            'start_date' => Carbon::yesterday(),
            'end_date' => Carbon::tomorrow(),
        ]);
    }

    #[Test]
    public function it_flashes_the_celebration_when_the_setup_is_skipped(): void
    {
        $response = $this->actingAs($this->user)->post(route('onboarding.skip'));

        $response->assertRedirect(route('dashboard'));
        $response->assertSessionHas('welcome_celebration', function (array $payload): bool {
            return $payload['user_name'] === $this->user->name
                && $payload['business_name'] === $this->branch->subscription->commercial_name
                && $payload['message'] !== '';
        });

        $this->assertNotNull($this->branch->subscription->fresh()->onboarding_completed_at);
    }

    #[Test]
    public function it_flashes_the_celebration_when_the_wizard_is_finished(): void
    {
        $this->seed(PlanItemSeeder::class);

        $response = $this->actingAs($this->user)->post(route('onboarding.finish'), [
            'limits' => [
                'limit_users' => 3,
                'limit_cash_registers' => 1,
                'limit_products' => 500,
                'limit_print_templates' => 2,
            ],
            'modules' => ['module_pos'],
        ]);

        $response->assertRedirect(route('dashboard'));
        $response->assertSessionHas('welcome_celebration');

        $this->assertNotNull($this->branch->subscription->fresh()->onboarding_completed_at);
    }

    #[Test]
    public function the_dashboard_receives_the_celebration_payload(): void
    {
        $this->actingAs($this->user)->post(route('onboarding.skip'));

        $this->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('flash.welcome_celebration.user_name', $this->user->name)
        );
    }
}
