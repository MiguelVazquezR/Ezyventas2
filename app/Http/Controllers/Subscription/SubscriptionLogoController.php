<?php

namespace App\Http\Controllers\Subscription;

use App\Actions\Subscription\DeleteSubscriptionLogoAction;
use App\Actions\Subscription\UploadSubscriptionLogoAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Subscription\DestroySubscriptionLogoRequest;
use App\Http\Requests\Subscription\StoreSubscriptionLogoRequest;
use Illuminate\Http\RedirectResponse;

class SubscriptionLogoController extends Controller
{
    public function __construct(
        private readonly UploadSubscriptionLogoAction $uploadLogoAction,
        private readonly DeleteSubscriptionLogoAction $deleteLogoAction,
    ) {
    }

    public function store(StoreSubscriptionLogoRequest $request): RedirectResponse
    {
        $subscription = $request->user()->branch->subscription;

        $this->uploadLogoAction->execute($subscription, $request->file('logo'));

        return back()->with('success', 'Logotipo actualizado correctamente.');
    }

    public function destroy(DestroySubscriptionLogoRequest $request): RedirectResponse
    {
        $subscription = $request->user()->branch->subscription;

        $this->deleteLogoAction->execute($subscription);

        return back()->with('success', 'Logotipo eliminado correctamente.');
    }
}
