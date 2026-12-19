<?php

declare(strict_types=1);

namespace Yoked\Programs;

use Throwable;
use Yoked\Ai\CallLog;
use Yoked\Ai\Claude;
use Yoked\Ai\ClaudeReply;
use Yoked\Ai\ClaudeRequest;
use Yoked\Ai\ClaudeUnavailable;

/**
 * Makes a program that is generating: asks Claude, checks the answer, gives one chance to fix
 * it, and saves the draft or the reason it failed.
 *
 * It runs after the response has gone, so it never throws: whatever happens ends in a saved
 * draft or a failed program.
 */
final class Generator
{
    public function __construct(
        private readonly Programs $programs,
        private readonly Candidates $candidates,
        private readonly CallLog $log,
        private readonly Claude $claude,
    ) {
    }

    public function run(int $programId): void
    {
        try {
            $this->generate($programId);
        } catch (Throwable $e) {
            error_log(sprintf('[yoked] program %d: %s: %s', $programId, $e::class, $e->getMessage()));
            $this->programs->fail($programId, 'error', $e::class . ': ' . $e->getMessage());
        }
    }

    /**
     * The request for a program, as it would be sent, for a dry run.
     *
     * @param array<string, mixed> $answers
     * @throws TooFewExercises
     */
    public function request(array $answers): ClaudeRequest
    {
        $brief = Brief::fromAnswers($answers);
        $candidates = $this->candidates->for($brief);
        $rules = Rules::for($brief, $candidates);
        return Prompt::generate($brief, $rules, $candidates, Schedule::trainingDays($brief->days, $brief->preferredDays, $brief->dayRule));
    }

    /**
     * What is wrong with a program written as JSON for these answers, by the same checks a reply
     * gets. Nothing is saved and nothing is sent: for checking a reply offline.
     *
     * @param array<string, mixed> $answers
     * @return list<string>
     * @throws TooFewExercises
     */
    public function check(array $answers, string $json): array
    {
        $brief = Brief::fromAnswers($answers);
        $candidates = $this->candidates->for($brief);
        try {
            $draft = Draft::parse($json);
        } catch (InvalidDraft $e) {
            return $e->errors;
        }
        return Validator::check($draft, Rules::for($brief, $candidates), $candidates);
    }

    private function generate(int $programId): void
    {
        $program = $this->programs->find($programId);
        if ($program === null || $program['status'] !== 'generating') {
            return;
        }
        $userId = (int) $program['user_id'];
        $answers = json_decode((string) $program['answers'], true);
        $brief = Brief::fromAnswers(is_array($answers) ? $answers : []);
        try {
            $candidates = $this->candidates->for($brief);
        } catch (TooFewExercises $e) {
            $this->programs->fail($programId, 'too_few_exercises', $e->getMessage());
            return;
        }
        $rules = Rules::for($brief, $candidates);
        $days = Schedule::trainingDays($brief->days, $brief->preferredDays, $brief->dayRule);

        if ($program['revises_id'] !== null) {
            $current = $this->programs->draftOf((int) $program['revises_id']);
            if ($current === null) {
                $this->programs->fail($programId, 'error', 'The draft being revised no longer exists.');
                return;
            }
            $request = Prompt::revise($brief, $rules, $candidates, $days, $current, (string) $program['revision_note']);
        } else {
            $request = Prompt::generate($brief, $rules, $candidates, $days);
        }

        try {
            $reply = $this->log->send($this->claude, $request, $userId, $programId);
            [$draft, $errors] = $this->read($reply, $rules, $candidates);
            if ($draft === null && $errors !== [] && $reply->finished()) {
                // One repair round, in the same conversation: Claude sees its own answer and
                // what was wrong with it.
                $repair = $request->continued($reply, Prompt::repair($errors), $request->purpose . '_repair');
                $reply = $this->log->send($this->claude, $repair, $userId, $programId);
                [$draft, $errors] = $this->read($reply, $rules, $candidates);
            }
        } catch (ClaudeUnavailable $e) {
            $this->programs->fail($programId, 'unavailable', $e->getMessage());
            return;
        }

        if ($draft !== null) {
            $this->programs->saveDraft($programId, $draft, $brief, $candidates);
            return;
        }
        $this->programs->fail(
            $programId,
            $reply->refused() ? 'refused' : 'invalid',
            implode("\n", $errors),
        );
    }

    /**
     * The draft in a reply, or what is wrong with it.
     *
     * @param array<string, Candidate> $candidates
     * @return array{Draft|null, list<string>}
     */
    private function read(ClaudeReply $reply, Rules $rules, array $candidates): array
    {
        if ($reply->refused()) {
            return [null, ['The request was declined' . ($reply->refusalCategory === null ? '.' : " ({$reply->refusalCategory}).")]];
        }
        if (!$reply->finished() || $reply->text === null) {
            return [null, ["The reply stopped early ({$reply->stopReason})."]];
        }
        try {
            $draft = Draft::parse($reply->text);
        } catch (InvalidDraft $e) {
            return [null, $e->errors];
        }
        $errors = Validator::check($draft, $rules, $candidates);
        return $errors === [] ? [$draft, []] : [null, $errors];
    }
}
