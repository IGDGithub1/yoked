<?php

declare(strict_types=1);

namespace Yoked\Ai;

/**
 * List prices in US dollars per million tokens, for the cost column in ai_calls.
 *
 * Cache writes (5-minute) cost 1.25 times input; cache reads are the model's own rate. A reply
 * that fell back to another model is priced at the model that served it, so the figure is an
 * estimate: the API's own fallback repricing is not modelled. Check the price list when a
 * model changes.
 */
final class Pricing
{
    /** @var array<string, array{input: float, output: float, cache_read: float}> */
    private const array MODELS = [
        'claude-opus-5-5' => ['input' => 4.0, 'output' => 20.0, 'cache_read' => 0.20],
        'claude-opus-5'   => ['input' => 5.0, 'output' => 25.0, 'cache_read' => 0.50],
        'claude-opus-4-8' => ['input' => 5.0, 'output' => 25.0, 'cache_read' => 0.50],
    ];

    /** Priced as the dearest known model when the model is not in the table. */
    private const array UNKNOWN = ['input' => 5.0, 'output' => 25.0, 'cache_read' => 0.50];

    public static function cost(ClaudeReply $reply): float
    {
        $price = self::MODELS[$reply->model] ?? self::UNKNOWN;
        $dollars = $reply->inputTokens * $price['input']
            + $reply->cacheWriteTokens * $price['input'] * 1.25
            + $reply->cacheReadTokens * $price['cache_read']
            + $reply->outputTokens * $price['output'];
        return round($dollars / 1_000_000, 6);
    }
}
