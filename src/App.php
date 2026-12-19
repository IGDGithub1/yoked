<?php

declare(strict_types=1);

namespace Yoked;

use Throwable;
use Yoked\Ai\AnthropicClaude;
use Yoked\Ai\CallLog;
use Yoked\Ai\Claude;
use Yoked\Auth\Auth;
use Yoked\Auth\Users;
use Yoked\Db\Db;
use Yoked\Db\Migrator;
use Yoked\Food\Barcodes;
use Yoked\Food\FoodChanges;
use Yoked\Food\FoodFacts;
use Yoked\Food\FoodLog;
use Yoked\Food\FoodSearch;
use Yoked\Food\OpenFoodFacts;
use Yoked\Http\Context;
use Yoked\Http\HttpError;
use Yoked\Http\Request;
use Yoked\Http\Response;
use Yoked\Http\Router;
use Yoked\Http\Session;
use Yoked\Programs\Candidates;
use Yoked\Programs\Generator;
use Yoked\Profile\BodyWeights;
use Yoked\Profile\Profile;
use Yoked\Programs\Programs;
use Yoked\Quiz\Quiz;
use Yoked\Routes\AccountRoutes;
use Yoked\Routes\ExerciseRoutes;
use Yoked\Routes\FoodRoutes;
use Yoked\Routes\HealthRoutes;
use Yoked\Routes\OfflineRoutes;
use Yoked\Routes\ProfileRoutes;
use Yoked\Routes\ProgramRoutes;
use Yoked\Routes\QaRoutes;
use Yoked\Routes\QuizRoutes;
use Yoked\Routes\SessionRoutes;
use Yoked\Routes\WorkoutRoutes;
use Yoked\Security\Csrf;
use Yoked\Security\RateLimit;
use Yoked\Workouts\Sync;
use Yoked\Workouts\Workouts;

/**
 * The API kernel: one request in, one response out.
 *
 * The front controller in public_html/api/index.php builds a Request from PHP's globals and
 * sends what comes back. Tests call handle() directly, so the whole API runs in-process against
 * a real database with no web server.
 */
final class App
{
    public readonly Users $users;
    public readonly Auth $auth;
    public readonly RateLimit $rateLimit;
    public readonly Quiz $quiz;
    public readonly BodyWeights $bodyWeights;
    public readonly Profile $profile;
    public readonly Candidates $candidates;
    public readonly Programs $programs;
    public readonly Workouts $workouts;
    public readonly Sync $sync;
    public readonly FoodLog $foodLog;
    private readonly Router $router;

    /**
     * @param Claude|null    $claude    the Claude client; built from config.php when first needed.
     *                                  Tests pass a fake.
     * @param FoodFacts|null $foodFacts packaged foods by barcode; Open Food Facts unless a test
     *                                  passes a fake
     */
    public function __construct(
        public readonly Config $config,
        public readonly Db $db,
        public readonly string $root,
        public readonly Clock $clock = new Clock(),
        private ?Claude $claude = null,
        private ?FoodFacts $foodFacts = null,
    ) {
        $this->users      = new Users($db);
        $this->auth       = new Auth($db, $this->users, $clock, $config->bool('session.secure', true));
        $this->rateLimit  = new RateLimit($db, $clock);
        $this->quiz       = new Quiz($db, $this->users);
        $this->bodyWeights = new BodyWeights($db, $clock);
        $this->profile    = new Profile($db, $this->users, $this->bodyWeights, $clock);
        $this->candidates = new Candidates($db);
        $this->programs   = new Programs($db, $clock);
        $this->workouts   = new Workouts($db, $clock, $this->programs);
        $this->sync       = new Sync($db, $clock, new FoodChanges($db, $clock, $this->bodyWeights));
        $this->foodLog    = new FoodLog($db);

        $this->router = new Router();
        HealthRoutes::register($this->router, $this);
        SessionRoutes::register($this->router, $this);
        AccountRoutes::register($this->router, $this);
        QuizRoutes::register($this->router, $this);
        ProfileRoutes::register($this->router, $this);
        ProgramRoutes::register($this->router, $this);
        WorkoutRoutes::register($this->router, $this);
        ExerciseRoutes::register($this->router, $this);
        FoodRoutes::register($this->router, $this);
        QaRoutes::register($this->router, $this);
        OfflineRoutes::register($this->router, $this);
    }

    /**
     * Claude, as config.php sets it up: `anthropic.api_key`, and `anthropic.model` if it should
     * be anything but the default.
     */
    public function claude(): Claude
    {
        return $this->claude ??= new AnthropicClaude(
            $this->config->string('anthropic.api_key'),
            $this->config->string('anthropic.model', AnthropicClaude::DEFAULT_MODEL),
        );
    }

    public function foodSearch(): FoodSearch
    {
        return new FoodSearch(new CallLog($this->db), $this->claude());
    }

    /**
     * Barcodes, looked up in Open Food Facts with the User-Agent config.php gives
     * (`food.user_agent`): Open Food Facts asks apps to say who they are.
     */
    public function barcodes(): Barcodes
    {
        $userAgent = $this->config->string('food.user_agent');
        $this->foodFacts ??= new OpenFoodFacts($userAgent === '' ? OpenFoodFacts::USER_AGENT : $userAgent);
        return new Barcodes($this->db, $this->clock, $this->foodFacts);
    }

    public function generator(): Generator
    {
        return new Generator($this->programs, $this->candidates, new CallLog($this->db), $this->claude());
    }

    public static function boot(string $root): self
    {
        date_default_timezone_set('UTC');
        $config = Config::load(Config::pathFor($root));
        return new self($config, Db::fromConfig($config), $root);
    }

    /**
     * Files the app writes, outside the web root: <site>/storage on the server. Tests point
     * `storage` in the config at a temporary folder.
     */
    public function storagePath(string $sub = ''): string
    {
        $base = rtrim($this->config->string('storage', $this->root . '/storage'), '/');
        return $sub === '' ? $base : $base . '/' . $sub;
    }

    /**
     * A line for the server's error log, for things worth a look that are not errors. Tests run
     * with env "test" and log nothing: PHPUnit would take the line for output.
     */
    public function log(string $line): void
    {
        if ($this->config->env() !== 'test') {
            error_log('[yoked] ' . $line);
        }
    }

    public function migrator(): Migrator
    {
        return new Migrator($this->db, $this->root . '/database/migrations');
    }

    public function handle(Request $request, Session $session): Response
    {
        $ctx = new Context($request, $session);
        try {
            Csrf::verify($ctx);
            $response = $this->router->dispatch($ctx);
        } catch (HttpError $e) {
            $response = $e->toResponse();
        } catch (Throwable $e) {
            error_log(sprintf('[yoked] %s: %s in %s:%d', $e::class, $e->getMessage(), $e->getFile(), $e->getLine()));
            $response = Response::json([
                'error' => 'Something went wrong on our side. Try again in a moment.',
                // The detail helps on dev and must never reach a user in production.
                ...($this->config->isProduction() ? [] : ['detail' => $e->getMessage()]),
            ], 500);
        }
        return $response->withCookies($ctx->cookies());
    }
}
