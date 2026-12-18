<?php

declare(strict_types=1);

namespace Yoked\Ai;

/**
 * Claude, as the app uses it: one structured-output request in, one reply out.
 *
 * The app talks to this interface only. Production uses AnthropicClaude; tests use a fake that
 * returns recorded replies, so the test suite never calls the API and never costs money.
 */
interface Claude
{
    /** The model requests are sent to. */
    public function model(): string;

    /** @throws ClaudeUnavailable when the API cannot be reached or rejects the request */
    public function send(ClaudeRequest $request): ClaudeReply;

    /**
     * Input tokens the request would use. The token-counting endpoint is free.
     *
     * @throws ClaudeUnavailable
     */
    public function countTokens(ClaudeRequest $request): int;
}
