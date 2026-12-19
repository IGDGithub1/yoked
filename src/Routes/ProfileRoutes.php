<?php

declare(strict_types=1);

namespace Yoked\Routes;

use Yoked\App;
use Yoked\Http\Context;
use Yoked\Http\HttpError;
use Yoked\Http\Response;
use Yoked\Http\Router;
use Yoked\Profile\Profile;
use Yoked\Profile\ProfileQuestions;
use Yoked\Profile\Targets;
use Yoked\Quiz\InvalidAnswers;
use Yoked\Quiz\Question;

/**
 * The profile (docs/specs/profile.md).
 *
 *   GET /api/profile   the questions, the saved answers and the targets
 *   PUT /api/profile   save some answers: { "answers": { "sex": "male", ... } }; null clears one
 *
 * Both return the whole state: `questions`, `answers` (heights in cm, weights in kg), `missing`
 * (required questions still unanswered), `skipped` (questions not asked, given the answers),
 * `complete`, and `targets` (null until complete). A rejected save returns 400 with `fields`:
 * question id => what to fix. Nothing is saved then.
 */
final class ProfileRoutes
{
    public static function register(Router $router, App $app): void
    {
        $router->get('profile', static function (Context $ctx) use ($app): Response {
            $userId = (int) $app->auth->require($ctx)['id'];
            return Response::json(self::state($app, $userId, $app->profile->answers($userId)));
        });

        $router->put('profile', static function (Context $ctx) use ($app): Response {
            $userId = (int) $app->auth->require($ctx)['id'];
            $input = $ctx->request->input('answers');
            if (!is_array($input) || (array_is_list($input) && $input !== [])) {
                throw HttpError::badRequest('Send the answers as an object keyed by question.');
            }
            /** @var array<string, mixed> $input */
            try {
                $answers = $app->profile->save($userId, $input);
            } catch (InvalidAnswers $e) {
                throw HttpError::badRequest('Check the highlighted answers and try again.', ['fields' => $e->errors]);
            }
            return Response::json(self::state($app, $userId, $answers));
        });
    }

    /**
     * @param array<string, mixed> $answers
     * @return array<string, mixed>
     */
    private static function state(App $app, int $userId, array $answers): array
    {
        $questions = $app->profile->questions();
        $missing = Profile::missing($answers, $questions);
        $targets = $missing === [] ? self::targetsFrom($app, $userId, $answers) : null;
        return [
            'version'   => ProfileQuestions::VERSION,
            'questions' => array_map(static fn(Question $q): array => $q->toArray(), $questions),
            // An empty object, not an empty list, so the app always gets the same shape.
            'answers'   => $answers === [] ? new \stdClass() : $answers,
            'missing'   => $missing,
            'skipped'   => Profile::skipped($answers),
            'complete'  => $missing === [],
            'targets'   => $targets?->toArray(),
        ];
    }

    /** Someone's targets, or null until their profile is done. */
    public static function targets(App $app, int $userId): ?Targets
    {
        $answers = $app->profile->answers($userId);
        return Profile::missing($answers, $app->profile->questions()) === [] ? self::targetsFrom($app, $userId, $answers) : null;
    }

    /** @param array<string, mixed> $answers */
    private static function targetsFrom(App $app, int $userId, array $answers): ?Targets
    {
        $days = $app->quiz->answers($userId)['days_per_week'] ?? 0;
        return Targets::from($answers, $app->profile->year(), is_int($days) ? $days : 0);
    }
}
