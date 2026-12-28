<?php

namespace App\Actions\Subscription;

use App\Models\Subscription;

class DeleteSubscriptionLogoAction
{
    public function execute(Subscription $subscription): void
    {
        $subscription->clearMediaCollection('logo');
    }
}
