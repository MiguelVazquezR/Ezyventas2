<?php

namespace App\Services\Voice;

/**
 * Deterministic matcher between a dicted product text and the catalog of the
 * branch. No model, no learning, no external calls: scores are plain numbers
 * the cashier can audit in the review panel.
 *
 * Scoring, from strongest to weakest:
 *  - exact SKU ("HAR-001")            1.00  identifier of the product itself
 *  - exact alias                     0.97  the name the business gave it
 *  - exact name                      0.95
 *  - partial name / alias            <= 0.90  coverage of the dicted tokens
 *  - brand + category only           <= 0.72  never enough to add on its own
 *
 * Decisions:
 *  - best score below LOW_CONFIDENCE  -> missing (nothing to offer)
 *  - best score below HIGH_CONFIDENCE -> review (three options at most)
 *  - runner-up within MARGIN          -> review (the dictation is ambiguous)
 *  - otherwise                         -> auto
 */
class VoiceProductMatcher
{
    public const HIGH_CONFIDENCE = 0.80;

    /** Minimum distance between the best and the second best to auto-accept. */
    public const MARGIN = 0.15;

    public const LOW_CONFIDENCE = 0.45;

    /** Options offered to the cashier when a line needs a decision. */
    public const MAX_OPTIONS = 3;

    public const STATUS_AUTO = 'auto';

    public const STATUS_REVIEW = 'review';

    public const STATUS_MISSING = 'missing';

    private const EXACT_SKU = 1.0;

    private const EXACT_ALIAS = 0.97;

    private const EXACT_NAME = 0.95;

    private const TEXT_CAP = 0.90;

    private const CONTEXT_CAP = 0.72;

    private const CONTEXT_BOOST = 0.03;

    private const BOOST_CEILING = 0.94;

    private const MIN_TOKEN_SIMILARITY = 0.60;

    public function __construct(
        private readonly VoiceTextNormalizer $normalizer,
    ) {}

    /**
     * Matches one dicted product text against the candidates of the branch.
     *
     * @param  array<int, array{id: int, name: string, name_tokens: array<int, string>, sku: string, aliases: array<int, array{text: string, tokens: array<int, string>}>, context_tokens: array<int, string>}>  $candidates
     * @return array{status: string, confidence: float, best_id: int|null, options: array<int, array{id: int, confidence: float}>}
     */
    public function match(array $candidates, ?string $query): array
    {
        $queryTokens = $this->normalizer->matchTokens($query);

        if ($queryTokens === [] || $candidates === []) {
            return $this->missing();
        }

        $queryText = implode(' ', $queryTokens);
        $querySku = $this->normalizer->normalizeSku($query);

        $scored = [];

        foreach ($candidates as $candidate) {
            $confidence = $this->score($candidate, $queryTokens, $queryText, $querySku);

            if ($confidence >= self::LOW_CONFIDENCE) {
                $scored[] = ['id' => $candidate['id'], 'confidence' => $confidence];
            }
        }

        if ($scored === []) {
            return $this->missing();
        }

        // Best score first; the id breaks ties so the answer is deterministic.
        usort($scored, fn (array $a, array $b) => [$b['confidence'], $a['id']] <=> [$a['confidence'], $b['id']]);

        $best = $scored[0];
        $runnerUp = $scored[1]['confidence'] ?? 0.0;

        $isConfident = $best['confidence'] >= self::HIGH_CONFIDENCE;
        $isAmbiguous = ($best['confidence'] - $runnerUp) < self::MARGIN;

        return [
            'status' => $isConfident && ! $isAmbiguous ? self::STATUS_AUTO : self::STATUS_REVIEW,
            'confidence' => $best['confidence'],
            'best_id' => $best['id'],
            'options' => array_slice($scored, 0, self::MAX_OPTIONS),
        ];
    }

    /**
     * Confidence of one candidate for the given dictation.
     *
     * @param  array{id: int, name: string, name_tokens: array<int, string>, sku: string, aliases: array<int, array{text: string, tokens: array<int, string>}>, context_tokens: array<int, string>}  $candidate
     * @param  array<int, string>  $queryTokens
     */
    public function score(array $candidate, array $queryTokens, string $queryText, string $querySku): float
    {
        if ($querySku !== '' && $candidate['sku'] !== '' && $candidate['sku'] === $querySku) {
            return self::EXACT_SKU;
        }

        $best = 0.0;

        foreach ($candidate['aliases'] as $alias) {
            $best = max($best, $this->textScore(
                $alias['text'],
                $alias['tokens'],
                $queryText,
                $queryTokens,
                self::EXACT_ALIAS,
            ));
        }

        $best = max($best, $this->textScore(
            $candidate['name'],
            $candidate['name_tokens'],
            $queryText,
            $queryTokens,
            self::EXACT_NAME,
        ));

        $contextCoverage = $this->coverage($queryTokens, $candidate['context_tokens']);
        $contextScore = self::CONTEXT_CAP * $contextCoverage;

        if ($contextScore > $best) {
            $best = $contextScore;
        } elseif ($best >= self::LOW_CONFIDENCE && $contextCoverage > 0.0) {
            // Brand and category never decide, they only break near ties.
            $best = min(self::BOOST_CEILING, $best + self::CONTEXT_BOOST * $contextCoverage);
        }

        return round($best, 4);
    }

    /**
     * @param  array<int, string>  $tokens
     * @param  array<int, string>  $queryTokens
     */
    private function textScore(string $text, array $tokens, string $queryText, array $queryTokens, float $exactScore): float
    {
        if ($tokens === [] || $queryText === '') {
            return 0.0;
        }

        if ($text === $queryText) {
            return $exactScore;
        }

        return self::TEXT_CAP * $this->coverage($queryTokens, $tokens);
    }

    /**
     * Share of the dicted tokens found in the candidate ("coca 600" against
     * "coca cola 600" is a perfect coverage).
     *
     * @param  array<int, string>  $queryTokens
     * @param  array<int, string>  $candidateTokens
     */
    private function coverage(array $queryTokens, array $candidateTokens): float
    {
        if ($queryTokens === [] || $candidateTokens === []) {
            return 0.0;
        }

        $total = 0.0;

        foreach ($queryTokens as $queryToken) {
            $best = 0.0;

            foreach ($candidateTokens as $candidateToken) {
                $best = max($best, $this->tokenSimilarity($queryToken, $candidateToken));

                if ($best === 1.0) {
                    break;
                }
            }

            $total += $best;
        }

        return $total / count($queryTokens);
    }

    private function tokenSimilarity(string $a, string $b): float
    {
        if ($a === $b) {
            return 1.0;
        }

        $lengthA = strlen($a);
        $lengthB = strlen($b);
        $longest = max($lengthA, $lengthB);

        if ($longest === 0) {
            return 1.0;
        }

        $score = 0.0;
        $shortest = min($lengthA, $lengthB);

        if ($shortest >= 3 && (str_starts_with($a, $b) || str_starts_with($b, $a))) {
            $score = 0.75 + 0.15 * ($shortest / $longest);
        }

        $ratio = 1 - (levenshtein($a, $b) / $longest);

        if ($ratio >= self::MIN_TOKEN_SIMILARITY) {
            $score = max($score, $ratio);
        }

        return $score;
    }

    /**
     * @return array{status: string, confidence: float, best_id: null, options: array<int, mixed>}
     */
    private function missing(): array
    {
        return [
            'status' => self::STATUS_MISSING,
            'confidence' => 0.0,
            'best_id' => null,
            'options' => [],
        ];
    }
}
