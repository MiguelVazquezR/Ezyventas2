<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Voice\ResolveVoiceCommandRequest;
use App\Services\Catalog\ProductCatalogService;
use App\Services\SmartCheckout\SmartPosSettingsService;
use App\Services\Voice\VoiceCatalogService;
use App\Services\Voice\VoiceProductMatcher;
use Illuminate\Http\JsonResponse;

/**
 * Resolves the lines of a voice dictation against the catalog of the branch.
 *
 * The browser parses and splits the dictation; the server decides which product
 * each line means (deterministic matcher) and returns the POS payload of the
 * candidates, so the panel can add an `auto` line straight to the cart or ask
 * the cashier to choose between the options of a `review` line.
 *
 * The business preference (`smartpos_settings.voice_enabled`) is re-validated on
 * every request: the flag the POS page received when it loaded authorises
 * nothing on its own. When voice is off the endpoint answers 403.
 *
 * POST /pos/voice/resolve
 *
 * ```json
 * {
 *   "results": [
 *     {
 *       "texto": "dos cocas de 600",
 *       "consulta": "cocas 600",
 *       "cantidad": 2,
 *       "unidad": null,
 *       "status": "auto",
 *       "confidence": 0.9,
 *       "requires_variant": false,
 *       "product": { "...": "POS payload (ProductCatalogService::payload)" },
 *       "options": []
 *     }
 *   ]
 * }
 * ```
 */
class VoiceResolveController extends Controller
{
    public function __construct(
        private readonly VoiceCatalogService $voiceCatalog,
        private readonly VoiceProductMatcher $matcher,
        private readonly ProductCatalogService $productCatalog,
        private readonly SmartPosSettingsService $smartPosSettings,
    ) {}

    public function __invoke(ResolveVoiceCommandRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! $this->smartPosSettings->voiceEnabledFor($user)) {
            return response()->json([
                'message' => 'El dictado por voz no está habilitado para este negocio.',
            ], 403);
        }

        $branchId = (int) $user->branch_id;
        $candidates = $this->voiceCatalog->candidatesFor($branchId);

        $matches = [];

        foreach ($request->validated('lines') as $line) {
            $matches[] = [
                'line' => $line,
                'match' => $this->matcher->match($candidates, $line['consulta']),
            ];
        }

        $payloads = $this->payloads($matches, $branchId);

        return response()->json([
            'results' => array_map(
                fn (array $entry): array => $this->present($entry, $payloads),
                $matches,
            ),
        ]);
    }

    /**
     * POS payload of every product involved (best match and options), loaded
     * with a single query so prices, promotions, variants and stock are the
     * very same the catalog shows.
     *
     * @param  array<int, array{line: array<string, mixed>, match: array<string, mixed>}>  $matches
     * @return array<int, array<string, mixed>>
     */
    private function payloads(array $matches, int $branchId): array
    {
        $ids = [];

        foreach ($matches as $entry) {
            foreach ($entry['match']['options'] as $option) {
                $ids[] = (int) $option['id'];
            }
        }

        $ids = array_values(array_unique($ids));

        if ($ids === []) {
            return [];
        }

        $products = $this->productCatalog
            ->queryForBranch($branchId)
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $payloads = [];

        foreach ($products as $id => $product) {
            $payloads[$id] = $this->productCatalog->payload($product, $branchId);
        }

        return $payloads;
    }

    /**
     * Response line: the parsed dictation plus the decision of the matcher.
     *
     * @param  array{line: array<string, mixed>, match: array<string, mixed>}  $entry
     * @param  array<int, array<string, mixed>>  $payloads
     * @return array<string, mixed>
     */
    private function present(array $entry, array $payloads): array
    {
        $line = $entry['line'];
        $match = $entry['match'];
        $product = $payloads[$match['best_id']] ?? null;

        $status = $product === null ? VoiceProductMatcher::STATUS_MISSING : $match['status'];

        // A product sold by variants cannot be added as is: the cashier picks
        // the variant in the panel, with the same modal the catalog uses.
        $requiresVariant = $product !== null && ! empty($product['variant_combinations']);

        if ($requiresVariant) {
            $status = VoiceProductMatcher::STATUS_REVIEW;
        }

        return [
            'texto' => $line['texto'] ?? null,
            'consulta' => $line['consulta'],
            'cantidad' => (float) $line['cantidad'],
            'unidad' => $line['unidad'] ?? null,
            'status' => $status,
            'confidence' => (float) $match['confidence'],
            'requires_variant' => $requiresVariant,
            'product' => $product,
            'options' => $this->options($entry, $payloads, $product, $requiresVariant, $status),
        ];
    }

    /**
     * Options of a line: none for `auto`, the single product when only its
     * variant is missing, and up to three candidates for `review`.
     *
     * @param  array{line: array<string, mixed>, match: array<string, mixed>}  $entry
     * @param  array<int, array<string, mixed>>  $payloads
     * @param  array<string, mixed>|null  $product
     * @return array<int, array{confidence: float, product: array<string, mixed>}>
     */
    private function options(array $entry, array $payloads, ?array $product, bool $requiresVariant, string $status): array
    {
        if ($status === VoiceProductMatcher::STATUS_MISSING) {
            return [];
        }

        if ($requiresVariant) {
            return [['confidence' => (float) $entry['match']['confidence'], 'product' => $product]];
        }

        if ($status === VoiceProductMatcher::STATUS_AUTO) {
            return [];
        }

        $options = [];

        foreach ($entry['match']['options'] as $option) {
            if (! isset($payloads[$option['id']])) {
                continue;
            }

            $options[] = [
                'confidence' => (float) $option['confidence'],
                'product' => $payloads[$option['id']],
            ];
        }

        return $options;
    }
}
