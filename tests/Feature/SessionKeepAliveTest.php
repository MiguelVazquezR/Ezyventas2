<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The POS stays open for a whole shift, so the browser pings this endpoint to
 * keep the authenticated session alive while the cashier is idle.
 */
class SessionKeepAliveTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_answers_an_authenticated_ping_without_content(): void
    {
        $branch = Branch::factory()->create();
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $branch->subscription->update(['onboarding_completed_at' => now()]);

        $response = $this->actingAs($user)->get(route('session.keep-alive'));

        $response->assertNoContent();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    #[Test]
    public function it_rejects_a_ping_from_a_guest(): void
    {
        $this->get(route('session.keep-alive'))->assertRedirect(route('login'));
    }
}
