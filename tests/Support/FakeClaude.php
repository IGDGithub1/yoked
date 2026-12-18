<?php

declare(strict_types=1);

namespace Yoked\Tests\Support;

use Closure;
use LogicException;
use Throwable;
use Yoked\Ai\Claude;
use Yoked\Ai\ClaudeReply;
use Yoked\Ai\ClaudeRequest;

/**
 * Claude for tests: returns the replies queued on it, in order, and keeps every request it was
 * sent. It never calls the API.
 */
final class FakeClaude implements Claude
{
    /** @var list<ClaudeReply|Throwable|Closure(ClaudeRequest): ClaudeReply> */
    public array $queue = [];

    /** @var list<ClaudeRequest> */
    public array $requests = [];

    /** @param ClaudeReply|Throwable|Closure(ClaudeRequest): ClaudeReply ...$replies */
    public function queue(ClaudeReply|Throwable|Closure ...$replies): void
    {
        foreach ($replies as $reply) {
            $this->queue[] = $reply;
        }
    }

    public function model(): string
    {
        return 'claude-opus-5-5';
    }

    public function send(ClaudeRequest $request): ClaudeReply
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue);
        if ($next === null) {
            throw new LogicException('FakeClaude was sent a request with no reply queued.');
        }
        if ($next instanceof Throwable) {
            throw $next;
        }
        return $next instanceof Closure ? $next($request) : $next;
    }

    public function countTokens(ClaudeRequest $request): int
    {
        return 1234;
    }

    /** A reply that finished, carrying $data as its JSON. */
    public static function json(mixed $data, int $inputTokens = 9000, int $outputTokens = 6000): ClaudeReply
    {
        $text = (string) json_encode($data);
        return new ClaudeReply(
            'end_turn',
            $text,
            'claude-opus-5-5',
            $inputTokens,
            $outputTokens,
            cacheWriteTokens: 5000,
            cacheReadTokens: 0,
            requestId: 'msg_test',
            content: [['type' => 'text', 'text' => $text]],
        );
    }

    public static function refusal(): ClaudeReply
    {
        return new ClaudeReply('refusal', null, 'claude-opus-5-5', 9000, 10, content: [], refusalCategory: 'cyber');
    }

    public static function cutOff(): ClaudeReply
    {
        return new ClaudeReply('max_tokens', '{"rationale": "Cut', 'claude-opus-5-5', 9000, 32000, content: []);
    }
}
