<?php

namespace App\Services\Subscriptions;

use App\Models\Subscription;

/**
 * Visual identity of the business on the screens and documents the customer
 * sees: the commercial name it trades with and the logo the merchant uploaded.
 *
 * The billing logo (the one printed on invoices) wins; when the merchant has
 * not uploaded one, the logo of the subscription is used instead.
 */
class SubscriptionBrandingService
{
    /** Commercial name of the business, or null when there is no subscription. */
    public function name(?Subscription $subscription): ?string
    {
        return $subscription?->commercial_name ?: null;
    }

    /** Public URL of the business logo, or null when it has not uploaded one. */
    public function logoUrl(?Subscription $subscription): ?string
    {
        if (!$subscription) {
            return null;
        }

        $profile = $subscription->fiscalProfiles()->orderByDesc('is_active')->first();
        $url = $profile?->getFirstMediaUrl('company_logo') ?: $subscription->getFirstMediaUrl('logo');

        return $url ?: null;
    }
}
