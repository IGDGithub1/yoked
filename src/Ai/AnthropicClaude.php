<?php

declare(strict_types=1);

namespace Yoked\Ai;

use Anthropic\Beta\Messages\BetaFallbackBlock;
use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Lib\Streaming\MessageAccumulator;
use Psr\Http\Client\ClientInterface;
use Throwable;

/**
 * Claude through the official PHP SDK.
 *
 * Every request:
 * - streams, so a long reply cannot time out the HTTP call, and is read to the end;
 * - asks for structured output (`output_config.format`) with effort set explicitly;
 * - leaves thinking to the model (adaptive is the only mode on this model);
 * - opts into server-side refusal fallbacks (`fallbacks: "default"`): if the model declines,
 *   the API retries on the model Anthropic recommends and returns that answer instead.
 */
final class AnthropicClaude implements Claude
{
    public const string DEFAULT_MODEL = 'claude-opus-5-5';
    public const string FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    private ?Client $client = null;

    /**
     * @param ClientInterface|null $transport an HTTP client to send requests with instead of the
     *                                        SDK's own; for tests, which must not reach the API
     */
    public function __construct(
        #[\SensitiveParameter]
        private readonly string $apiKey,
        private readonly string $model,
        private readonly ?ClientInterface $transport = null,
    ) {
    }

    public function model(): string
    {
        return $this->model;
    }

    public function send(ClaudeRequest $request): ClaudeReply
    {
        try {
            $stream = $this->client()->beta->messages->createStream(
                maxTokens: $request->maxTokens,
                messages: $request->messages,
                model: $this->model,
                fallbacks: 'default',
                outputConfig: [
                    'effort' => $request->effort,
                    'format' => ['type' => 'json_schema', 'schema' => $request->schema],
                ],
                system: self::system($request),
                betas: [self::FALLBACK_BETA],
            );
            $accumulator = MessageAccumulator::forBetaMessages();
            foreach ($stream as $event) {
                $accumulator->accumulate($event);
            }
            $message = $accumulator->message();
        } catch (ClaudeUnavailable $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new ClaudeUnavailable($e::class . ': ' . $e->getMessage(), 0, $e);
        }
        if (!$message instanceof BetaMessage) {
            throw new ClaudeUnavailable('The stream did not produce a message.');
        }

        return new ClaudeReply(
            stopReason: $message->stopReason ?? 'unknown',
            text: self::text($message),
            model: $message->model,
            inputTokens: $message->usage->inputTokens,
            outputTokens: $message->usage->outputTokens,
            cacheWriteTokens: $message->usage->cacheCreationInputTokens ?? 0,
            cacheReadTokens: $message->usage->cacheReadInputTokens ?? 0,
            requestId: $message->id,
            content: $message->content,
            refusalCategory: $message->stopDetails?->category,
        );
    }

    public function countTokens(ClaudeRequest $request): int
    {
        try {
            return $this->client()->beta->messages->countTokens(
                messages: $request->messages,
                model: $this->model,
                outputConfig: [
                    'effort' => $request->effort,
                    'format' => ['type' => 'json_schema', 'schema' => $request->schema],
                ],
                system: self::system($request),
            )->inputTokens;
        } catch (ClaudeUnavailable $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new ClaudeUnavailable($e::class . ': ' . $e->getMessage(), 0, $e);
        }
    }

    private function client(): Client
    {
        if ($this->apiKey === '') {
            throw new ClaudeUnavailable('No Anthropic API key is set: add anthropic.api_key to config.php.');
        }
        $options = $this->transport === null
            ? [
                // Seconds to wait for a response to start, and for the next event once it has.
                // Thinking at high effort can be quiet for a while.
                'timeout'           => 120.0,
                'streamIdleTimeout' => 600.0,
                'maxRetries'        => 2,
            ]
            : ['transporter' => $this->transport, 'streamingTransporter' => $this->transport, 'maxRetries' => 0];
        return $this->client ??= new Client(apiKey: $this->apiKey, requestOptions: $options);
    }

    /**
     * System blocks, the last marked for caching.
     *
     * @return list<array{type: 'text', text: string, cacheControl?: array{type: 'ephemeral'}}>
     */
    private static function system(ClaudeRequest $request): array
    {
        $blocks = [];
        $last = count($request->system) - 1;
        foreach ($request->system as $i => $text) {
            $blocks[] = $i === $last
                ? ['type' => 'text', 'text' => $text, 'cacheControl' => ['type' => 'ephemeral']]
                : ['type' => 'text', 'text' => $text];
        }
        return $blocks;
    }

    /**
     * The reply's text. After a fallback, only what the serving model wrote counts: a stream
     * keeps the declining model's partial output before the fallback block.
     */
    private static function text(BetaMessage $message): ?string
    {
        $parts = [];
        foreach ($message->content as $block) {
            if ($block instanceof BetaFallbackBlock) {
                $parts = [];
            } elseif ($block instanceof BetaTextBlock) {
                $parts[] = $block->text;
            }
        }
        return $parts === [] ? null : implode('', $parts);
    }
}
