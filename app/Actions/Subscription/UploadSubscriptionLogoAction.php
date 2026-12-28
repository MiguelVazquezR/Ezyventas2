<?php

namespace App\Actions\Subscription;

use App\Models\Subscription;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class UploadSubscriptionLogoAction
{
    public function execute(Subscription $subscription, UploadedFile $logo): void
    {
        // The 'logo' media collection is singleFile(), so the new file replaces the previous one.
        $subscription->addMedia($logo)
            ->usingFileName(Str::slug($subscription->slug) . '-logo.' . $logo->extension())
            ->toMediaCollection('logo');
    }
}
