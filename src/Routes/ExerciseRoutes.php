<?php

declare(strict_types=1);

namespace Yoked\Routes;

use Yoked\App;
use Yoked\Http\Context;
use Yoked\Http\HttpError;
use Yoked\Http\Response;
use Yoked\Http\Router;
use Yoked\Quiz\Questions;

/**
 * The exercise library.
 *
 *   GET /api/exercises/{slug}   { exercise }: muscles, equipment, cues and instructions
 */
final class ExerciseRoutes
{
    public static function register(Router $router, App $app): void
    {
        $router->get('exercises/{slug}', static function (Context $ctx, array $params) use ($app): Response {
            $app->auth->require($ctx);
            $row = $app->db->one('SELECT * FROM exercises WHERE slug = ?', [$params['slug'] ?? '']);
            if ($row === null) {
                throw HttpError::notFound('That exercise was not found.');
            }
            $aliases = $app->db->all('SELECT alias FROM exercise_aliases WHERE exercise_id = ? ORDER BY alias', [(int) $row['id']]);

            $labels = [];
            foreach (Questions::equipmentGroups() as $group) {
                foreach ($group['items'] as [$equipment, $label]) {
                    $labels[$equipment->value] = $label;
                }
            }
            $named = static fn(string $value, array $labels = []): array => [
                'value' => $value,
                'label' => $labels[$value] ?? ucfirst(str_replace('_', ' ', $value)),
            ];

            return Response::json(['exercise' => [
                'slug'              => (string) $row['slug'],
                'name'              => (string) $row['name'],
                'category'          => (string) $row['category'],
                'pattern'           => (string) $row['pattern'],
                'level'             => $row['level'],
                'load_type'         => (string) $row['load_type'],
                'programmable'      => (bool) $row['programmable'],
                'equipment'         => array_map(static fn(string $e): array => $named($e, $labels), self::list($row['equipment'])),
                'primary_muscle'    => $row['primary_muscle'] === null ? null : $named((string) $row['primary_muscle']),
                'secondary_muscles' => array_map(static fn(string $m): array => $named($m), self::list($row['secondary_muscles'])),
                'cues'              => self::list($row['cues']),
                'instructions'      => self::list($row['instructions']),
                'aliases'           => array_map(static fn(array $a): string => (string) $a['alias'], $aliases),
            ]]);
        });
    }

    /** @return list<string> */
    private static function list(mixed $json): array
    {
        $value = json_decode((string) $json, true);
        return is_array($value) ? array_values(array_map('strval', $value)) : [];
    }
}
