<?php

declare(strict_types=1);

namespace Yoked\Routes;

use Yoked\App;
use Yoked\Http\Context;
use Yoked\Http\HttpError;
use Yoked\Http\Response;
use Yoked\Http\Router;
use Yoked\Programs\Brief;
use Yoked\Programs\Programs;
use Yoked\Programs\TooFewExercises;
use Yoked\Quiz\Quiz;

/**
 * Programs.
 *
 *   POST /api/programs                start making a draft from the saved answers (202)
 *   GET  /api/programs/current        { program, failure }: the newest program being made, draft
 *                                     or active, and the newest failure if it is more recent
 *   GET  /api/programs/{id}           { program }: one of your programs, for polling
 *   POST /api/programs/{id}/revise    { note }: make a revised draft from a draft (202)
 *   POST /api/programs/{id}/start     { week: "this" | "next" }: start a draft on that Monday
 *   POST /api/programs/{id}/repeat    { week: "this" | "next" }: once its four weeks are over, run
 *                                     the active program again from that Monday, as a copy
 *
 * Making a program takes a minute or so, longer than a request may run on shared hosting. The
 * POST saves a program that is generating and answers at once; the work carries on after the
 * response, and the app polls until the program is a draft or has failed.
 */
final class ProgramRoutes
{
    /** Programs and revisions a person may ask for in a day. Each costs a Claude call. */
    public const int DAILY_LIMIT = 8;
    public const int NOTE_LENGTH = 500;

    public static function register(Router $router, App $app): void
    {
        $router->post('programs', static function (Context $ctx) use ($app): Response {
            $userId = (int) $app->auth->require($ctx)['id'];
            $answers = $app->quiz->answers($userId);
            $missing = Quiz::missing($answers);
            if ($missing !== []) {
                throw HttpError::badRequest('Finish the quiz first, then make your program.', ['missing' => $missing]);
            }
            $busy = $app->programs->generating($userId);
            if ($busy !== null) {
                return Response::json(['program' => $app->programs->output($busy)], 202);
            }
            try {
                $app->candidates->for(Brief::fromAnswers($answers));
            } catch (TooFewExercises) {
                throw HttpError::badRequest(Programs::failure('too_few_exercises', false)['message']);
            }
            self::limit($app, $userId);
            $id = $app->programs->create($userId, $answers);
            return self::making($app, $id);
        });

        $router->get('programs/current', static function (Context $ctx) use ($app): Response {
            $userId = (int) $app->auth->require($ctx)['id'];
            // Each week's days say which workouts are done, so close any left open first.
            $app->workouts->finishStale($userId);
            return Response::json($app->programs->current($userId));
        });

        $router->get('programs/{id}', static function (Context $ctx, array $params) use ($app): Response {
            $program = self::own($app, $ctx, $params);
            return Response::json(['program' => $app->programs->output((int) $program['id'])]);
        });

        $router->post('programs/{id}/revise', static function (Context $ctx, array $params) use ($app): Response {
            $program = self::own($app, $ctx, $params);
            $userId = (int) $program['user_id'];
            if ($program['status'] !== 'draft') {
                throw HttpError::badRequest('Only a draft can be changed this way. Make a new program instead.');
            }
            $note = $ctx->request->input('note');
            $note = is_string($note) ? trim($note) : '';
            if ($note === '' || mb_strlen($note) > self::NOTE_LENGTH) {
                throw HttpError::badRequest('Say what should change, in up to ' . self::NOTE_LENGTH . ' characters.');
            }
            if ($app->programs->generating($userId) !== null) {
                throw HttpError::badRequest('Your program is still being made. Wait for it to finish, then try again.');
            }
            self::limit($app, $userId);
            $answers = json_decode((string) $program['answers'], true);
            $id = $app->programs->create($userId, is_array($answers) ? $answers : [], (int) $program['id'], $note);
            return self::making($app, $id);
        });

        $router->post('programs/{id}/start', static function (Context $ctx, array $params) use ($app): Response {
            $user = $app->auth->require($ctx);
            $program = self::own($app, $ctx, $params);
            if ($program['status'] !== 'draft') {
                throw HttpError::badRequest('Only a draft can be started.');
            }
            $week = $ctx->request->input('week');
            if (!in_array($week, ['this', 'next'], true)) {
                throw HttpError::badRequest('Choose to start this week or next week.');
            }
            $app->programs->start((int) $program['id'], $app->programs->startDate($week, (string) ($user['timezone'] ?? 'UTC')));
            return Response::json(['program' => $app->programs->output((int) $program['id'])]);
        });

        $router->post('programs/{id}/repeat', static function (Context $ctx, array $params) use ($app): Response {
            $user = $app->auth->require($ctx);
            $program = self::own($app, $ctx, $params);
            $timezone = (string) ($user['timezone'] ?? 'UTC');
            if ($program['status'] !== 'active' || !$app->programs->isOver($program, $timezone)) {
                throw HttpError::badRequest('A program can be run again once its four weeks are over.');
            }
            $week = $ctx->request->input('week');
            if (!in_array($week, ['this', 'next'], true)) {
                throw HttpError::badRequest('Choose to start this week or next week.');
            }
            $id = $app->programs->repeat((int) $program['id'], $app->programs->startDate($week, $timezone));
            return Response::json(['program' => $app->programs->output($id)], 201);
        });
    }

    /** 202 with the program, and the work to make it after the response has gone. */
    private static function making(App $app, int $id): Response
    {
        return Response::json(['program' => $app->programs->output($id)], 202)
            ->then(static function () use ($app, $id): void {
                $app->generator()->run($id);
            });
    }

    private static function limit(App $app, int $userId): void
    {
        if (!$app->rateLimit->hit("programs:user:{$userId}", self::DAILY_LIMIT, 86400)) {
            throw HttpError::tooManyRequests('You have asked for several programs today. Try again tomorrow.');
        }
    }

    /**
     * The signed-in person's program named in the path. Anyone else's is "not found".
     *
     * @param array<string, string> $params
     * @return array<string, mixed>
     */
    private static function own(App $app, Context $ctx, array $params): array
    {
        $userId = (int) $app->auth->require($ctx)['id'];
        $id = $params['id'] ?? '';
        $program = ctype_digit($id) ? $app->programs->find((int) $id) : null;
        if ($program === null || (int) $program['user_id'] !== $userId) {
            throw HttpError::notFound('That program was not found.');
        }
        return $program;
    }
}
