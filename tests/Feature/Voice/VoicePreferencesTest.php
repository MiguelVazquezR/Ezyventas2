<?php

namespace Tests\Feature\Voice;

use App\Enums\PlanItemType;
use App\Http\Middleware\CheckOnboardingStatus;
use App\Http\Middleware\CheckSubscriptionStatus;
use App\Http\Middleware\EnsureSubscriptionScope;
use App\Models\Branch;
use App\Models\PlanItem;
use App\Models\Role;
use App\Models\SmartPosSetting;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\SubscriptionVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * On/off switch of the voice product entry: off by default, turned on and off
 * from the Point of Sale itself.
 *
 * The switch is shared with the bulk scale (`smartpos_settings`), so every test
 * that flips one flag also asserts the other one was left alone. No permission
 * of its own is required: `pos.access` is the only gate, like the scale.
 */
class VoicePreferencesTest extends TestCase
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
        // users of these tests are regular ones.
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
    public function it_is_off_by_default_for_every_tenant(): void
    {
        $this->assertDatabaseCount('smartpos_settings', 0);

        $this->get(route('pos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('voice.enabled', false));

        $this->resolve()->assertForbidden();
    }

    #[Test]
    public function it_enables_and_disables_the_dictation_from_the_terminal(): void
    {
        $this->putJson(route('pos.voice.preferences.update'), ['voice_enabled' => true])
            ->assertOk()
            ->assertJsonPath('message', 'Preferencias actualizadas.')
            ->assertJsonPath('voice_enabled', true);

        $this->assertDatabaseHas('smartpos_settings', [
            'subscription_id' => $this->branch->subscription_id,
            'voice_enabled' => true,
        ]);

        $this->resolve()->assertOk();

        $this->get(route('pos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('voice.enabled', true));

        $this->putJson(route('pos.voice.preferences.update'), ['voice_enabled' => false])
            ->assertOk()
            ->assertJsonPath('voice_enabled', false);

        $this->resolve()->assertForbidden();

        $this->get(route('pos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('voice.enabled', false));
    }

    #[Test]
    public function it_leaves_the_scale_flag_untouched(): void
    {
        $this->putJson(route('pos.smart-checkout.preferences.update'), ['scale_enabled' => true])
            ->assertOk();

        $this->putJson(route('pos.voice.preferences.update'), ['voice_enabled' => true])
            ->assertOk();

        $row = SmartPosSetting::where('subscription_id', $this->branch->subscription_id)->firstOrFail();
        $this->assertTrue($row->scale_enabled);
        $this->assertTrue($row->voice_enabled);

        // Turning the voice off must not switch the scale off.
        $this->putJson(route('pos.voice.preferences.update'), ['voice_enabled' => false])
            ->assertOk();

        $row->refresh();
        $this->assertTrue($row->scale_enabled);
        $this->assertFalse($row->voice_enabled);

        $this->getJson(route('pos.smart-checkout.scale.settings'))->assertOk();

        // ...and the other way round.
        $this->putJson(route('pos.smart-checkout.preferences.update'), ['scale_enabled' => false])
            ->assertOk();

        $row->refresh();
        $this->assertFalse($row->voice_enabled);
        $this->assertFalse($row->scale_enabled);
    }

    #[Test]
    public function an_employee_with_pos_access_can_flip_the_switch(): void
    {
        $role = Role::create(['name' => 'Cajero', 'branch_id' => $this->branch->id]);
        $role->givePermissionTo(Permission::where('name', 'pos.access')->firstOrFail());

        $employee = User::factory()->create(['branch_id' => $this->branch->id]);
        $employee->assignRole($role);

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($employee)
            ->putJson(route('pos.voice.preferences.update'), ['voice_enabled' => true])
            ->assertOk()
            ->assertJsonPath('voice_enabled', true);

        $this->assertDatabaseHas('smartpos_settings', [
            'subscription_id' => $this->branch->subscription_id,
            'voice_enabled' => true,
        ]);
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
            ->putJson(route('pos.voice.preferences.update'), ['voice_enabled' => true])
            ->assertForbidden();

        $this->assertDatabaseCount('smartpos_settings', 0);
    }

    #[Test]
    public function it_never_touches_another_subscription(): void
    {
        $this->putJson(route('pos.voice.preferences.update'), ['voice_enabled' => true])
            ->assertOk();

        $otherBranch = $this->makeTenant();
        $otherUser = User::factory()->create(['branch_id' => $otherBranch->id]);

        $this->actingAs($otherUser)
            ->putJson(route('pos.voice.preferences.update'), ['voice_enabled' => false])
            ->assertOk()
            ->assertJsonPath('voice_enabled', false);

        // A keeps its own flag...
        $this->assertDatabaseHas('smartpos_settings', [
            'subscription_id' => $this->branch->subscription_id,
            'voice_enabled' => true,
        ]);

        // ...and B has its own row.
        $this->assertDatabaseHas('smartpos_settings', [
            'subscription_id' => $otherBranch->subscription_id,
            'voice_enabled' => false,
        ]);

        // The terminal of B never dictates with the flag of A.
        $this->actingAs($otherUser);
        $this->resolve()->assertForbidden();

        $this->actingAs($this->user)
            ->get(route('pos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('voice.enabled', true));
    }

    #[Test]
    public function it_rejects_an_empty_or_non_boolean_body(): void
    {
        $this->putJson(route('pos.voice.preferences.update'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['voice_enabled'])
            ->assertJsonPath('message', 'Indica si el dictado por voz está habilitado.');

        $this->putJson(route('pos.voice.preferences.update'), ['voice_enabled' => 'sí'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['voice_enabled'])
            ->assertJsonPath('message', 'La preferencia del dictado por voz debe ser verdadera o falsa.');

        $this->assertDatabaseCount('smartpos_settings', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | HELPERS
    |--------------------------------------------------------------------------
    */

    /**
     * Posts a one-line dictation to the resolve endpoint.
     */
    private function resolve(): TestResponse
    {
        return $this->postJson(route('pos.voice.resolve'), [
            'lines' => [[
                'cantidad' => 1,
                'unidad' => null,
                'consulta' => 'coca',
                'texto' => 'una coca',
            ]],
        ]);
    }

    /**
     * Branch of a fresh tenant with the Point of Sale module contracted. The
     * permissions of the feature only work when their module ("Punto de Venta")
     * is one of the contracted module names.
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
