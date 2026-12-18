<?php

declare(strict_types=1);

namespace Yoked\Ai;

/**
 * What came back from one request.
 *
 * `text` is the structured output (JSON) when the reply finished normally. `content` is the
 * reply's content blocks as the API sent them, to send back unchanged when the conversation
 * continues: thinking blocks must not be altered.
 */
final readonly class ClaudeReply
{
    public function __construct(
        public string $stopReason,
        public ?string $text,
        public string $model,
        public int $inputTokens,
        public int $outputTokens,
        public int $cacheWriteTokens = 0,
        public int $cacheReadTokens = 0,
        public ?string $requestId = null,
        public mixed $content = null,
        public ?string $refusalCategory = null,
    ) {
    }

    public function finished(): bool
    {
        return $this->stopReason === 'end_turn' && $this->text !== null;
    }

    public function refused(): bool
    {
        return $this->stopReason === 'refusal';
    }

    public function cutOff(): bool
    {
        return in_array($this->stopReason, ['max_tokens', 'model_context_window_exceeded'], true);
    }
}
