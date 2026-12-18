<?php

declare(strict_types=1);

namespace Yoked\Ai;

use Throwable;
use Yoked\Db\Db;

/**
 * Every call to Claude goes in ai_calls: tokens, cost, time taken and how it ended.
 */
final class CallLog
{
    public function __construct(private readonly Db $db)
    {
    }

    /**
     * Send the request and record it, whatever happens.
     *
     * @throws ClaudeUnavailable
     */
    public function send(Claude $claude, ClaudeRequest $request, ?int $userId, ?int $programId): ClaudeReply
    {
        $started = hrtime(true);
        try {
            $reply = $claude->send($request);
        } catch (Throwable $e) {
            $this->record($claude->model(), $request->purpose, $userId, $programId, null, $started, $e->getMessage());
            throw $e instanceof ClaudeUnavailable ? $e : new ClaudeUnavailable($e->getMessage(), 0, $e);
        }
        $this->record($claude->model(), $request->purpose, $userId, $programId, $reply, $started, null);
        return $reply;
    }

    private function record(
        string $model,
        string $purpose,
        ?int $userId,
        ?int $programId,
        ?ClaudeReply $reply,
        int|float $started,
        ?string $error,
    ): void {
        $status = match (true) {
            $reply === null    => 'error',
            $reply->refused()  => 'refused',
            $reply->cutOff()   => 'cut_off',
            default            => 'ok',
        };
        $this->db->run(
            'INSERT INTO ai_calls (user_id, program_id, purpose, model, served_model, status, input_tokens,
                output_tokens, cache_write_tokens, cache_read_tokens, cost_usd, duration_ms, request_id,
                stop_reason, error)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $userId,
                $programId,
                $purpose,
                $model,
                $reply?->model,
                $status,
                $reply->inputTokens ?? 0,
                $reply->outputTokens ?? 0,
                $reply->cacheWriteTokens ?? 0,
                $reply->cacheReadTokens ?? 0,
                $reply === null ? 0 : Pricing::cost($reply),
                (int) round((hrtime(true) - $started) / 1_000_000),
                $reply?->requestId,
                $reply?->stopReason,
                $error === null ? null : mb_substr($error, 0, 2000),
            ],
        );
    }
}
