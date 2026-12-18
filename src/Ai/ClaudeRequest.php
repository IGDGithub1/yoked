<?php

declare(strict_types=1);

namespace Yoked\Ai;

/**
 * One request: a system prompt, the conversation so far, and the JSON schema the reply must
 * follow.
 *
 * The system prompt is a list of blocks. The last one is marked for prompt caching, so put what
 * stays the same across a generation and its repair round there (the instructions and the
 * candidate exercises) and what varies in the messages.
 */
final readonly class ClaudeRequest
{
    /**
     * @param list<string> $system
     * @param list<array{role: 'user'|'assistant', content: mixed}> $messages
     * @param array<string, mixed> $schema
     * @param 'low'|'medium'|'high'|'xhigh'|'max' $effort
     */
    public function __construct(
        public string $purpose,
        public array $system,
        public array $messages,
        public array $schema,
        public string $effort = 'high',
        public int $maxTokens = 32000,
    ) {
    }

    /**
     * The same conversation, continued: Claude's reply exactly as it came (thinking included),
     * then a new user message.
     */
    public function continued(ClaudeReply $reply, string $userText, string $purpose): self
    {
        return new self(
            $purpose,
            $this->system,
            [
                ...$this->messages,
                ['role' => 'assistant', 'content' => $reply->content],
                ['role' => 'user', 'content' => $userText],
            ],
            $this->schema,
            $this->effort,
            $this->maxTokens,
        );
    }
}
