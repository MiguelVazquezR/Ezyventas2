<?php

namespace App\Services\GiftCards;

use App\Enums\TemplateType;
use App\Models\PrintTemplate;
use App\Models\Subscription;

/**
 * Artwork of the gift card sold at the point of sale.
 *
 * The merchant customizes the palette, the ornament and the background of the
 * card in a print template of its own; the text layout never changes. This
 * service reads that single template and always answers with a complete design,
 * so the terminal can paint a card even before the merchant customizes it —or
 * when the business has no gift card template yet.
 */
class GiftCardDesignService
{
    /** Ornaments the card can wear on top of its background. */
    public const ORNAMENTS = ['bow', 'ribbon', 'stars', 'sparkles', 'confetti', 'none'];

    /** Patterns painted behind the text of the card. */
    public const PATTERNS = ['bubbles', 'gift_box', 'stars', 'confetti', 'none'];

    /** Colors of the design, written as `#RRGGBB`. */
    public const COLOR_KEYS = ['from', 'to', 'accent'];

    /** Shape every color of the design has to have. */
    public const HEX_PATTERN = '/^#[0-9a-fA-F]{6}$/';

    /** Sunset card: the artwork every business starts with. */
    public const DEFAULT_DESIGN = [
        'from' => '#FE6A12',
        'to' => '#FBBF24',
        'accent' => '#FDE68A',
        'ornament' => 'bow',
        'pattern' => 'bubbles',
    ];

    /**
     * Design the point of sale paints for the given business.
     *
     * @return array{from: string, to: string, accent: string, ornament: string, pattern: string}
     */
    public function forSubscription(?Subscription $subscription): array
    {
        if (! $subscription) {
            return self::DEFAULT_DESIGN;
        }

        $template = PrintTemplate::query()
            ->where('subscription_id', $subscription->id)
            ->where('type', TemplateType::GIFT_CARD)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();

        return $this->normalize($template?->content['config'] ?? []);
    }

    /**
     * Complete design: unknown colors, ornaments or patterns fall back to the
     * defaults, so a template saved by hand never breaks the card.
     *
     * @return array{from: string, to: string, accent: string, ornament: string, pattern: string}
     */
    public function normalize(mixed $design): array
    {
        $design = is_array($design) ? $design : [];
        $normalized = self::DEFAULT_DESIGN;

        foreach (self::COLOR_KEYS as $key) {
            $color = $design[$key] ?? null;

            if (is_string($color) && preg_match(self::HEX_PATTERN, $color) === 1) {
                $normalized[$key] = strtoupper($color);
            }
        }

        $ornament = $design['ornament'] ?? null;

        if (is_string($ornament) && in_array($ornament, self::ORNAMENTS, true)) {
            $normalized['ornament'] = $ornament;
        }

        $pattern = $design['pattern'] ?? null;

        if (is_string($pattern) && in_array($pattern, self::PATTERNS, true)) {
            $normalized['pattern'] = $pattern;
        }

        return $normalized;
    }
}
