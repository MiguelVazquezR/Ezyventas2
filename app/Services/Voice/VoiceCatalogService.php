<?php

namespace App\Services\Voice;

use App\Models\Product;
use App\Services\Catalog\ProductCatalogService;
use Illuminate\Support\Facades\Cache;

/**
 * Lightweight catalog used to match a voice dictation.
 *
 * The POS catalog holds prices, promotions, variants and components; the
 * matcher needs none of that: only the names, the SKUs and the context of the
 * products the cashier can actually sell in the branch. Building that list is
 * the expensive part (seven thousand products), so it is cached per branch and
 * matched in memory.
 */
class VoiceCatalogService
{
    private const CACHE_TTL_SECONDS = 300;

    public function __construct(
        private readonly ProductCatalogService $productCatalog,
        private readonly VoiceTextNormalizer $normalizer,
    ) {}

    /**
     * Candidates of the branch, already normalized for the matcher.
     *
     * @return array<int, array{id: int, name: string, name_tokens: array<int, string>, sku: string, aliases: array<int, array{text: string, tokens: array<int, string>}>, context_tokens: array<int, string>}>
     */
    public function candidatesFor(int $branchId): array
    {
        return Cache::remember(
            $this->cacheKey($branchId),
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->buildCandidates($branchId),
        );
    }

    /**
     * Drops the cached catalog of the branch (a product or an alias changed).
     */
    public function forgetForBranch(int $branchId): void
    {
        Cache::forget($this->cacheKey($branchId));
    }

    private function cacheKey(int $branchId): string
    {
        return "voice-catalog:{$branchId}";
    }

    /**
     * @return array<int, array{id: int, name: string, name_tokens: array<int, string>, sku: string, aliases: array<int, array{text: string, tokens: array<int, string>}>, context_tokens: array<int, string>}>
     */
    private function buildCandidates(int $branchId): array
    {
        // The POS catalog query decides what is sellable (branch, `show_in_pos`,
        // ordering); its eager loads are dropped because only a few columns are
        // needed here.
        return $this->productCatalog
            ->queryForBranch($branchId)
            ->setEagerLoads([])
            ->select(['id', 'name', 'sku', 'brand_id', 'category_id'])
            ->with(['brand:id,name', 'category:id,name'])
            ->get()
            ->map(function (Product $product): array {
                $nameTokens = $this->normalizer->matchTokens($product->name);

                return [
                    'id' => $product->id,
                    'name' => implode(' ', $nameTokens),
                    'name_tokens' => $nameTokens,
                    'sku' => $this->normalizer->normalizeSku($product->sku),
                    // Synonyms dictated by the business: filled once the alias
                    // table exists (phase 3 of the voice entry).
                    'aliases' => [],
                    'context_tokens' => array_values(array_unique(array_merge(
                        $this->normalizer->matchTokens($product->brand?->name),
                        $this->normalizer->matchTokens($product->category?->name),
                    ))),
                ];
            })
            ->values()
            ->all();
    }
}
