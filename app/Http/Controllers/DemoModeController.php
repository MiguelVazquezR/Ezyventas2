<?php

namespace App\Http\Controllers;

use App\Actions\Demo\DisableDemoModeAction;
use App\Models\Subscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DemoModeController extends Controller
{
    public function __construct(
        private readonly DisableDemoModeAction $disableDemoModeAction,
    ) {}

    /**
     * Deactivates the trial mode of the account of the authenticated owner.
     *
     * It is irreversible: the demo records are purged and the flag never comes
     * back, so the only way to use the account from here on is with real data.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $subscription = $user?->branch?->subscription;

        abort_unless($user && $user->isOwner(), 403);
        abort_unless($subscription instanceof Subscription, 403);
        abort_unless($subscription->demoModeEnabled(), 403, 'El modo prueba ya está desactivado.');

        $this->disableDemoModeAction->execute($subscription);

        return redirect()
            ->route('dashboard')
            ->with('success', 'Desactivaste el modo prueba. Se eliminaron los registros de ejemplo y conservamos los tuyos.');
    }
}
