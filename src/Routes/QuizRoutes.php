<?php

declare(strict_types=1);

namespace Yoked\Routes;

use Yoked\App;
use Yoked\Http\Context;
use Yoked\Http\HttpError;
use Yoked\Http\Response;
use Yoked\Http\Router;
use Yoked\Quiz\InvalidAnswers;
use Yoked\Quiz\Question;
use Yoked\Quiz\Questions;
use Yoked\Quiz\Quiz;

/**
 * The training quiz.
 *
 *   GET /api/quiz   the questions, the exercises the pickers offer, and the saved answers
 *   PUT /api/quiz   save some answers: { "answers": { "goal": "muscle", ... } }; null clears one
 *
 * Both return `answers`, `missing` (required questions still unanswered) and `complete`.
 * A rejected save returns 400 with `fields`: question id => what to fix. Nothing is saved then.
 */
final class QuizRoutes
{
    public static function register(Router $router, App $app): void
    {
        $router->get('quiz', static function (Context $ctx) use ($app): Response {
            $userId = (int) $app->auth->require($ctx)['id'];
            return Response::json([
                'version'   => Questions::VERSION,
                'questions' => array_map(static fn(Question $q): array => $q->toArray(), Questions::all()),
                'exercises' => $app->quiz->exercises(),
                ...self::state($app->quiz->answers($userId)),
            ]);
        });

        $router->put('quiz', static function (Context $ctx) use ($app): Response {
            $userId = (int) $app->auth->require($ctx)['id'];
            $input = $ctx->request->input('answers');
            if (!is_array($input) || (array_is_list($input) && $input !== [])) {
                throw HttpError::badRequest('Send the answers as an object keyed by question.');
            }
            /** @var array<string, mixed> $input */
            try {
                $answers = $app->quiz->save($userId, $input);
            } catch (InvalidAnswers $e) {
                throw HttpError::badRequest('Check the highlighted answers and try again.', ['fields' => $e->errors]);
            }
            return Response::json(self::state($answers));
        });
    }

    /**
     * @param array<string, mixed> $answers
     * @return array{answers: array<string, mixed>|object, missing: list<string>, complete: bool}
     */
    private static function state(array $answers): array
    {
        $missing = Quiz::missing($answers);
        return [
            // An empty object, not an empty list, so the app always gets the same shape.
            'answers'  => $answers === [] ? new \stdClass() : $answers,
            'missing'  => $missing,
            'complete' => $missing === [],
        ];
    }
}
