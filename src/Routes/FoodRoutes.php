<?php

declare(strict_types=1);

namespace Yoked\Routes;

use Yoked\App;
use Yoked\Food\Barcodes;
use Yoked\Food\Food;
use Yoked\Food\FoodFactsUnavailable;
use Yoked\Food\FoodSearch;
use Yoked\Food\SearchFailed;
use Yoked\Http\Context;
use Yoked\Http\HttpError;
use Yoked\Http\Response;
use Yoked\Http\Router;
use Yoked\LocalDate;

/**
 * Food tracking (docs/specs/food-tracking.md). Adding, changing and removing foods, favourites
 * and weights go through POST /api/sync (Yoked\Food\FoodChanges), so they wait on the phone
 * with no signal.
 *
 *   GET  /api/food/day?date=YYYY-MM-DD   a day (today when no date): `meals` (breakfast, lunch,
 *                                        dinner, snacks: their entries), `totals`, `weight`,
 *                                        `targets` (null until the profile is done), `today`
 *   GET  /api/food/usuals                { usuals }: favourites, then foods eaten often
 *   POST /api/food/search                { query } → { foods }: Claude, in the person's words
 *   GET  /api/food/barcode/{code}        { food, guess }: Open Food Facts, else Claude's guess
 *
 * A food is { name, serving, serving_g, calories, protein, carbs, fibre, fat }, for one serving.
 */
final class FoodRoutes
{
    /** Barcode lookups a person may make in an hour; Claude's guesses also count as searches. */
    public const int BARCODE_LIMIT = 120;

    public const string SEARCH_DOWN = 'Searching is not working right now. Add it by hand, or from your usuals.';

    public static function register(Router $router, App $app): void
    {
        $router->get('food/day', static function (Context $ctx) use ($app): Response {
            $user = $app->auth->require($ctx);
            $userId = (int) $user['id'];
            $today = $app->bodyWeights->today((string) ($user['timezone'] ?? 'UTC'));
            $asked = $ctx->request->query['date'] ?? '';
            $date = $asked === '' ? $today : LocalDate::parse($asked);
            if ($date === null) {
                throw HttpError::badRequest('Ask for a day as YYYY-MM-DD.');
            }
            return Response::json([
                ...$app->foodLog->day($userId, $date),
                'today'   => $today,
                'targets' => ProfileRoutes::targets($app, $userId)?->toArray(),
            ]);
        });

        $router->get('food/usuals', static function (Context $ctx) use ($app): Response {
            $user = $app->auth->require($ctx);
            $today = $app->bodyWeights->today((string) ($user['timezone'] ?? 'UTC'));
            return Response::json(['usuals' => $app->foodLog->usuals((int) $user['id'], $today)]);
        });

        $router->post('food/search', static function (Context $ctx) use ($app): Response {
            $userId = (int) $app->auth->require($ctx)['id'];
            $query = Food::text($ctx->request->input('query'));
            if ($query === '') {
                throw HttpError::badRequest('Type what you ate.');
            }
            if (mb_strlen($query) > FoodSearch::QUERY_LENGTH) {
                throw HttpError::badRequest('Keep it to ' . FoodSearch::QUERY_LENGTH . ' characters: a meal at a time.');
            }
            self::searchAllowed($app, $userId);
            try {
                $foods = $app->foodSearch()->search($userId, $query);
            } catch (SearchFailed $e) {
                $app->log("food search failed for user {$userId}: {$e->getMessage()}");
                throw new HttpError(503, self::SEARCH_DOWN);
            }
            return Response::json(['foods' => array_map(static fn(Food $f): array => $f->toArray(), $foods)]);
        });

        $router->get('food/barcode/{code}', static function (Context $ctx, array $params) use ($app): Response {
            $userId = (int) $app->auth->require($ctx)['id'];
            $code = $params['code'] ?? '';
            if (preg_match(Barcodes::CODE, $code) !== 1) {
                throw HttpError::badRequest('A barcode is 8 to 14 digits. Check the number and try again.');
            }
            if (!$app->rateLimit->hit("food-barcode:user:{$userId}", self::BARCODE_LIMIT, 3600)) {
                throw HttpError::tooManyRequests('That is a lot of scans in an hour. Add the food by hand, or try again later.');
            }
            try {
                $packet = $app->barcodes()->find($code);
            } catch (FoodFactsUnavailable $e) {
                $app->log("barcode lookup failed: {$e->getMessage()}");
                throw new HttpError(503, 'Barcodes are not working right now. Search for the food, or add it by hand.');
            }
            if ($packet !== null) {
                return Response::json(['food' => $packet->food()->toArray(), 'guess' => false, 'reference' => $code]);
            }
            // Not in Open Food Facts: Claude sometimes knows the product, and a guess the person
            // can correct beats a dead end. It costs a search.
            self::searchAllowed($app, $userId);
            try {
                $guess = $app->foodSearch()->guessBarcode($userId, $code);
            } catch (SearchFailed $e) {
                $app->log("barcode guess failed for user {$userId}: {$e->getMessage()}");
                $guess = null;
            }
            if ($guess === null) {
                throw HttpError::notFound('That barcode is not known yet. Search for the food, or add it by hand.');
            }
            return Response::json(['food' => $guess->toArray(), 'guess' => true, 'reference' => $code]);
        });
    }

    private static function searchAllowed(App $app, int $userId): void
    {
        if (!$app->rateLimit->hit("food-search:user:{$userId}", FoodSearch::LIMIT, 3600)) {
            throw HttpError::tooManyRequests('That is a lot of searches in an hour. Add it by hand or from your usuals, or try again later.');
        }
    }
}
