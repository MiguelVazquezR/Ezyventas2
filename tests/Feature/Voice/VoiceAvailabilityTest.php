<?php

namespace Tests\Feature\Voice;

use App\Enums\PlanItemType;
use App\Http\Middleware\CheckOnboardingStatus;
use App\Http\Middleware\CheckSubscriptionStatus;
use App\Http\Middleware\EnsureSubscriptionScope;
use App\Models\Branch;
use App\Models\PlanItem;
use App\Models\Product;
use App\Models\SmartPosSetting;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\SubscriptionVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * The voice product entry has no business preference: it is one more tool of the
 * terminal and works for every tenant from the first dictation, without turning
 * anything on in `smartpos_settings`.
 */
class VoiceAvailabilityTest extends TestCase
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

        $this->actingAs($this->user);
    }

    #[Test]
    public function it_dictates_without_any_preference_row(): void
    {
        $product = Product::factory()->withStock($this->branch->id, 12)->create([
            'name' => 'Coca-Cola 600 ml',
            'sku' => 'COC-600',
            'selling_price' => 18.50,
        ]);

        // Nothing to switch on: the tenant has no smartpos_settings row at all.
        $this->assertDatabaseCount('smartpos_settings', 0);

        $this->postJson(route('pos.voice.resolve'), ['lines' => [[
            'cantidad' => 2,
            'unidad' => null,
            'consulta' => 'cocas 600',
            'texto' => 'cocas 600',
        ]]])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'auto')
            ->assertJsonPath('results.0.product.id', $product->id);
    }

    #[Test]
    public function the_scale_preference_does_not_gate_the_dictation(): void
    {
        Product::factory()->withStock($this->branch->id, 12)->create([
            'name' => 'Coca-Cola 600 ml',
            'sku' => 'COC-600',
            'selling_price' => 18.50,
        ]);

        $line = [[
            'cantidad' => 2,
            'unidad' => null,
            'consulta' => 'cocas 600',
            'texto' => 'cocas 600',
        ]];

        // The only flag the row still holds is the bulk scale: turning the scale
        // off must not take the microphone away.
        SmartPosSetting::create([
            'subscription_id' => $this->branch->subscription_id,
            'scale_enabled' => false,
        ]);

        $this->postJson(route('pos.voice.resolve'), ['lines' => $line])->assertOk();

        SmartPosSetting::query()
            ->where('subscription_id', $this->branch->subscription_id)
            ->update(['scale_enabled' => true]);

        $this->postJson(route('pos.voice.resolve'), ['lines' => $line])->assertOk();
    }

    #[Test]
    public function the_terminal_receives_no_voice_prop(): void
    {
        // Nothing to decide in the page: the microphone is always there, so the
        // POS has no voice preference to send to the browser.
        $props = $this->get(route('pos.index'))->assertOk()->viewData('page')['props'];

        $this->assertArrayNotHasKey('voice', $props);
    }

    #[Test]
    public function the_preference_endpoint_and_its_column_are_gone(): void
    {
        $this->assertFalse(Route::has('pos.voice.preferences.update'));
        $this->assertTrue(Route::has('pos.voice.resolve'));
        $this->assertFalse(Schema::hasColumn('smartpos_settings', 'voice_enabled'));
    }

    /*
    |--------------------------------------------------------------------------
    | HELPERS
    |--------------------------------------------------------------------------
    */

    /**
     * Branch of a fresh tenant with the Point of Sale module contracted.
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
