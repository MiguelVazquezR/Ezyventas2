<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Signing out has to land on the login screen: the landing page sells the
 * product, and a cashier who just closed the shift is not a visitor.
 */
class LogoutRedirectTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_sends_the_user_to_the_login_screen_after_signing_out(): void
    {
        $branch = Branch::factory()->create();
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $branch->subscription->update(['onboarding_completed_at' => now()]);

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
