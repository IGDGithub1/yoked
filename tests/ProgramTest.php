<?php

declare(strict_types=1);

namespace Yoked\Tests;

use Yoked\Ai\ClaudeRequest;
use Yoked\Ai\ClaudeUnavailable;
use Yoked\Http\Response;
use Yoked\Tests\Support\FakeClaude;
use Yoked\Tests\Support\ProgramFixtures as F;
use Yoked\Tests\Support\TestCase;
use Yoked\Tests\Support\TestClient;

/**
 * Making, revising and starting a program, through the API. Claude is the fake: no test here
 * calls the API.
 */
final class ProgramTest extends TestCase
{
    public function testSignInIsRequired(): void
    {
        $browser = $this->browser();
        $browser->get('session');
        self::assertSame(401, $browser->post('programs')->status);
        self::assertSame(401, $browser->get('programs/current')->status);
        self::assertSame(401, $browser->get('programs/1')->status);
        self::assertSame(401, $browser->get('exercises/back-squat')->status);
    }

    public function testTheQuizMustBeFinishedFirst(): void
    {
        $browser = $this->signedIn();
        $browser->put('quiz', ['answers' => ['goal' => 'muscle']]);
        $response = $browser->post('programs');
        self::assertSame(400, $response->status);
        self::assertSame('Finish the quiz first, then make your program.', $this->data($response)['error']);
        self::assertContains('experience', $this->data($response)['missing']);
        self::assertSame([], $this->claude->requests);
    }

    public function testAProgramIsMadeAfterTheResponse(): void
    {
        $browser = $this->ready();
        $browser->runAfterWork = false;
        $this->claude->queue(FakeClaude::json(F::program()));

        $response = $browser->post('programs');
        self::assertSame(202, $response->status);
        $program = $this->data($response)['program'];
        self::assertSame('generating', $program['status']);
        self::assertSame([], $program['sessions']);
        self::assertSame('generating', $this->data($browser->get('programs/current'))['program']['status']);
        self::assertSame([], $this->claude->requests, 'nothing is asked until the response has gone');

        $browser->runDeferred();

        $current = $this->data($browser->get('programs/current'));
        self::assertNull($current['failure']);
        $program = $current['program'];
        self::assertSame('draft', $program['status']);
        self::assertStringStartsWith('Three full-body sessions', $program['rationale']);
        self::assertSame('muscle', $program['answers']['goal']);
        self::assertSame('2027-01-04T12:00:00Z', $program['finished_at']);
        self::assertNull($program['start_date']);

        // Monday, Wednesday, Friday, lettered in order.
        self::assertSame(['A', 'B', 'C'], array_column($program['sessions'], 'code'));
        self::assertSame([1, 3, 5], array_column($program['sessions'], 'weekday'));
        self::assertSame(['training', 'training', 'training'], array_column($program['sessions'], 'kind'));
        $first = $program['sessions'][0];
        self::assertSame('Full body: squat and bench', $first['name']);
        self::assertSame(50, $first['minutes']);
        self::assertSame('dead-bug', $first['slots'][0]['exercise']['slug'], 'the core wake-up opens the session');
        $slot = $first['slots'][1];
        self::assertSame(['slug' => 'back-squat', 'name' => 'Back Squat', 'category' => 'strength'], $slot['exercise']);
        self::assertSame(['unit' => 'reps', 'min' => 6, 'max' => 10], $slot['target']);
        self::assertSame(3, $slot['sets']);
        self::assertSame(2, $slot['rir']);
        self::assertSame('Brace before each rep.', $slot['note']);
        self::assertSame(['unit' => 'seconds', 'min' => 30, 'max' => 45], $program['sessions'][2]['slots'][6]['target']);

        // Four weeks, worked out from the scheme.
        self::assertSame(['Calibrate', 'Build', 'Push', 'Lighter week'], array_column($program['weeks'], 'label'));
        self::assertSame([false, false, false, true], array_column($program['weeks'], 'deload'));
        $targets = array_column($program['weeks'][0]['targets'], null, 'slot_id');
        self::assertSame(['slot_id' => $slot['id'], 'sets' => 3, 'min' => 6, 'max' => 10, 'rir' => 3, 'all_out' => false], $targets[$slot['id']]);
        $deload = array_column($program['weeks'][3]['targets'], null, 'slot_id');
        self::assertSame(['slot_id' => $slot['id'], 'sets' => 2, 'min' => 6, 'max' => 10, 'rir' => 3, 'all_out' => false], $deload[$slot['id']]);
        self::assertNull($program['weeks'][0]['starts_on']);

        // What Claude was sent.
        self::assertCount(1, $this->claude->requests);
        $request = $this->sent(0);
        self::assertSame('program', $request->purpose);
        self::assertSame('high', $request->effort);
        self::assertStringContainsString('Sessions: exactly 3, one for each training day.', (string) $request->messages[0]['content']);

        // And what it cost.
        $call = $this->db->one('SELECT * FROM ai_calls');
        self::assertNotNull($call);
        self::assertSame('program', $call['purpose']);
        self::assertSame('ok', $call['status']);
        self::assertSame('end_turn', $call['stop_reason']);
        self::assertSame(9000, (int) $call['input_tokens']);
        self::assertSame(6000, (int) $call['output_tokens']);
        self::assertSame(5000, (int) $call['cache_write_tokens']);
        // 9,000 x $4 + 6,000 x $20 + 5,000 x $5 (cache writes), per million.
        self::assertSame('0.181000', $call['cost_usd']);
        self::assertSame((int) $program['id'], (int) $call['program_id']);
    }

    public function testMachinesAndCablesGoAllOutOnTheLastSetToBuildMuscle(): void
    {
        $program = $this->made([]);
        // Week by week, for intermediate lifters: calibrate, build, push, lighter.
        $allOut = fn(string $slug): array => $this->each($program, $slug, 'all_out');

        self::assertSame([false, true, true, false], $allOut('lat-pulldown'), 'a cable');
        self::assertSame([false, true, true, false], $allOut('chest-supported-row'), 'a machine');
        self::assertSame([false, true, true, false], $allOut('triceps-pushdown'), 'in a superset too');
        self::assertSame([false, false, false, false], $allOut('leg-press'), 'not the big machine squats');
        self::assertSame([false, false, false, false], $allOut('machine-hip-thrust'), 'nor the hinges');
        self::assertSame([false, false, false, false], $allOut('cable-crunch'), 'nor core work');
        self::assertSame([false, false, false, false], $allOut('db-lateral-raise'), 'free weights stop short');
        self::assertSame([false, false, false, false], $allOut('barbell-bench-press'));
        self::assertSame([false, false, false, false], $allOut('plank'), 'a hold');

        // The other sets keep the week's effort.
        self::assertSame([3, 2, 2, 3], $this->each($program, 'lat-pulldown', 'rir'));
        self::assertSame([3, 2, 1, 3], $this->each($program, 'db-lateral-raise', 'rir'));
    }

    public function testOtherGoalsKeepEverySetShortOfFailure(): void
    {
        $program = $this->made(['goal' => 'strength']);
        self::assertSame([false, false, false, false], $this->each($program, 'lat-pulldown', 'all_out'));
    }

    public function testEverySetButAnAllOutOneLeavesARep(): void
    {
        $draft = F::program();
        $draft['sessions'][0]['slots'][5]['rir'] = 0; // the dumbbell lateral raise
        $program = $this->made([], $draft);
        self::assertSame([3, 2, 1, 3], $this->each($program, 'db-lateral-raise', 'rir'));
        self::assertSame([false, false, false, false], $this->each($program, 'db-lateral-raise', 'all_out'));
    }

    public function testSessionsGoOnThePreferredDays(): void
    {
        $browser = $this->ready(['preferred_days' => ['tue', 'thu', 'sat']]);
        $this->claude->queue(FakeClaude::json(F::program()));
        $browser->post('programs');
        $program = $this->data($browser->get('programs/current'))['program'];
        self::assertSame([2, 4, 6], array_column($program['sessions'], 'weekday'));
    }

    public function testCardioSessionsGoOnDaysOff(): void
    {
        $browser = $this->ready(['cardio' => 'sessions']);
        $program = F::program();
        $program['cardio_sessions'][] = F::session('Easy ride', 'Steady cardio', [F::slot('upright-bike', 1, 1200, 1800, null, 30)]);
        $this->claude->queue(FakeClaude::json($program));
        $browser->post('programs');

        $sessions = $this->data($browser->get('programs/current'))['program']['sessions'];
        // Training is lettered first; the ride goes on the first free day.
        self::assertSame(['A', 'D', 'B', 'C'], array_column($sessions, 'code'));
        self::assertSame([1, 2, 3, 5], array_column($sessions, 'weekday'));
        self::assertSame('cardio', $sessions[1]['kind']);
        self::assertSame(['unit' => 'seconds', 'min' => 1200, 'max' => 1800], $sessions[1]['slots'][0]['target']);
        self::assertNull($sessions[1]['slots'][0]['rir']);
    }

    public function testCardioSessionsGoOnlyOnDaysThePersonPicked(): void
    {
        $browser = $this->ready(['cardio' => 'sessions', 'preferred_days' => ['mon', 'tue', 'wed', 'thu', 'fri']]);
        $program = F::program();
        $ride = F::session('Easy ride', 'Steady cardio', [F::slot('upright-bike', 1, 1200, 1800, null, 30)]);
        $program['cardio_sessions'] = [$ride, $ride];
        $this->claude->queue(FakeClaude::json($program));
        $browser->post('programs');

        $sessions = $this->data($browser->get('programs/current'))['program']['sessions'];
        // Training Mon, Wed, Fri; the two rides on the picked days left, never the weekend.
        self::assertSame([1, 2, 3, 4, 5], array_column($sessions, 'weekday'));
        self::assertSame(['training', 'cardio', 'training', 'cardio', 'training'], array_column($sessions, 'kind'));
    }

    public function testEasySessionsCanGoOnOtherDaysWhenMostlyIsChosen(): void
    {
        $days = ['days' => ['mon', 'wed', 'fri'], 'rule' => 'mostly'];
        $browser = $this->ready(['cardio' => 'sessions', 'experience' => 'beginner', 'preferred_days' => $days]);
        $program = F::program();
        $program['cardio_sessions'] = [F::session('Easy ride', 'Steady cardio', [F::slot('upright-bike', 1, 1200, 1800, null, 30)], null)];
        $this->claude->queue(FakeClaude::json($program));
        $browser->post('programs');

        $sessions = $this->data($browser->get('programs/current'))['program']['sessions'];
        // Every picked day has training, so the ride goes on another day.
        self::assertSame([1, 2, 3, 5], array_column($sessions, 'weekday'));
        self::assertSame([false, true, false, false], array_column($sessions, 'optional'));
    }

    public function testCardioDaysArePartOfTheProgramAndBuildEachWeek(): void
    {
        $browser = $this->ready(['goal' => 'endurance', 'days_per_week' => 4, 'preferred_days' => ['days' => ['mon', 'tue', 'thu', 'fri'], 'rule' => 'only']]);
        $this->claude->queue(FakeClaude::json(F::cardioProgram()));
        $browser->post('programs');
        $program = $this->data($browser->get('programs/current'))['program'];
        self::assertSame('draft', $program['status'], (string) json_encode($program['failure']));

        $sessions = $program['sessions'];
        // Lifting Monday and Thursday, cardio between: the two full-body sessions are not back to back.
        self::assertSame([1, 2, 4, 5], array_column($sessions, 'weekday'));
        self::assertSame(['training', 'cardio', 'training', 'cardio'], array_column($sessions, 'kind'));
        self::assertSame(['A', 'B', 'C', 'D'], array_column($sessions, 'code'));
        self::assertSame([false, false, false, false], array_column($sessions, 'optional'));
        // A cardio day gets the warm-up: 5 + 1.5 to set up + 30 minutes of rowing.
        self::assertSame(35, $sessions[1]['minutes']);
        // On the machine it uses; the full-body sessions on the rower.
        self::assertSame(['rower', 'rower', 'rower', 'upright-bike'], array_map(static fn(array $s): string => $s['warm_up']['slug'], $sessions));
        self::assertSame(['slug' => 'upright-bike', 'name' => 'Upright Bike'], $sessions[3]['warm_up']);

        // The steady row builds to its full length in week 3 and eases off in week 4.
        $row = $sessions[1]['slots'][0]['id'];
        $intervals = $sessions[3]['slots'][0]['id'];
        $squat = $sessions[0]['slots'][1]['id'];
        $target = static fn(array $week, int $slot): array => array_column($week['targets'], null, 'slot_id')[$slot];
        self::assertSame([1200, 1380, 1500, 1080], array_map(static fn(array $w): int => $target($w, $row)['min'], $program['weeks']));
        self::assertSame([6, 7, 8, 5], array_map(static fn(array $w): int => $target($w, $intervals)['sets'], $program['weeks']));
        self::assertSame([3, 3, 3, 2], array_map(static fn(array $w): int => $target($w, $squat)['sets'], $program['weeks']));
        self::assertNull($target($program['weeks'][0], $row)['rir']);
        self::assertNotSame('', $program['weeks'][0]['cardio_note']);

        $message = (string) $this->sent(0)->messages[0]['content'];
        self::assertStringContainsString('Cardio days among them (kind "cardio"): exactly 2; the other 2 are lifting sessions.', $message);
    }

    public function testABonusSessionComesInTheHardestWeekOnly(): void
    {
        $browser = $this->ready(['preferred_days' => ['days' => ['mon', 'tue', 'thu'], 'rule' => 'mostly']]);
        $program = F::program();
        $program['bonus_session'] = F::session('Bonus: shoulders and arms', 'A little extra for the hardest week', [
            F::slot('dead-bug', 1, 6, 8, 3, 30),
            F::slot('db-lateral-raise', 3, 12, 15, 1, 60),
            F::slot('db-curl', 3, 10, 12, 1, 60, null, 'A'),
            F::slot('triceps-pushdown', 3, 10, 12, 1, 60, null, 'A'),
        ]);
        $this->claude->queue(FakeClaude::json($program));
        $browser->post('programs');
        $output = $this->data($browser->get('programs/current'))['program'];
        self::assertSame('draft', $output['status'], (string) json_encode($output['failure']));

        $sessions = array_column($output['sessions'], null, 'code');
        $bonus = $sessions['D'];
        self::assertSame('Bonus: shoulders and arms', $bonus['name']);
        self::assertTrue($bonus['optional']);
        self::assertSame(3, $bonus['only_week']);
        // Not on a training day, and as far from them as it can be: Saturday.
        self::assertSame(6, $bonus['weekday']);
        foreach ($output['weeks'] as $week) {
            $ids = array_column($week['days'], 'session_id');
            self::assertSame($week['number'] === 3, in_array($bonus['id'], $ids, true), "week {$week['number']}");
            self::assertCount($week['number'] === 3 ? 4 : 3, $ids);
        }

        // A revision sees it as Claude wrote it.
        $this->claude->queue(FakeClaude::json($program));
        $browser->post("programs/{$output['id']}/revise", ['note' => 'Fine as it is.']);
        $message = (string) $this->sent(1)->messages[0]['content'];
        self::assertStringContainsString('"bonus_session": {', $message);
        self::assertStringContainsString('"kind": "lifting"', $message);
    }

    public function testOptionalSessionsAreTheSameEveryWeek(): void
    {
        $days = ['days' => ['mon', 'tue', 'thu', 'fri'], 'rule' => 'mostly'];
        $browser = $this->ready(['goal' => 'endurance', 'days_per_week' => 4, 'cardio' => 'sessions', 'preferred_days' => $days]);
        $program = F::cardioProgram();
        $program['cardio_sessions'] = [F::session('Easy spins', 'Light rounds on the bike', [F::slot('upright-bike', 6, 30, 45, null, 60)], null)];
        $program['bonus_session'] = F::session('Bonus sprints', 'Short, hard rounds', [F::slot('rower', 6, 30, 40, null, 90)], 'cardio');
        $this->claude->queue(FakeClaude::json($program));
        $browser->post('programs');
        $output = $this->data($browser->get('programs/current'))['program'];
        self::assertSame('draft', $output['status'], (string) json_encode($output['failure']));

        $byName = array_column($output['sessions'], null, 'name');
        $easy = $byName['Easy spins'];
        $bonus = $byName['Bonus sprints'];
        // Shown to the nearest 5 minutes. Easy cardio is its own warm-up: 1.5 to set up
        // + 6 x 45 s + 5 x 60 s rest = 11 minutes, about 10.
        self::assertSame(10, $easy['minutes']);
        // A cardio bonus gets one, as the checks counted it: 5 + 1.5 + 6 x 40 s + 5 x 90 s = 18
        // minutes, about 20 (13, about 15, without it).
        self::assertSame(20, $bonus['minutes']);
        self::assertNull($easy['warm_up']);
        self::assertSame(['slug' => 'rower', 'name' => 'Rowing Machine'], $bonus['warm_up']);
        // The lighter week leaves the easy rounds as written.
        $sets = static fn(array $week): int => array_column($week['targets'], null, 'slot_id')[$easy['slots'][0]['id']]['sets'];
        self::assertSame([6, 6, 6, 6], array_map($sets, $output['weeks']));
    }

    public function testEachSessionWarmsUpOnAMachineThePersonHas(): void
    {
        $browser = $this->signedIn();
        $warmUps = function (array $answers, ?array $draft = null) use ($browser): array {
            $browser->put('quiz', ['answers' => F::answers($answers)]);
            $this->claude->queue(FakeClaude::json($draft ?? F::program()));
            $browser->post('programs');
            $current = $this->data($browser->get('programs/current'));
            self::assertNull($current['failure'], (string) json_encode($current['failure']));
            $program = $current['program'];
            return array_map(static fn(array $s): ?string => $s['warm_up']['slug'] ?? null, $program['sessions']);
        };

        // Full-body days: the rower first, then the elliptical.
        self::assertSame(['rower', 'rower', 'rower'], $warmUps([]));
        $noRower = array_values(array_diff(F::answers()['equipment'], ['rower']));
        self::assertSame(['elliptical', 'elliptical', 'elliptical'], $warmUps(['equipment' => $noRower]));

        // A day that is mostly legs: the bike.
        $draft = F::program();
        $draft['sessions'][1]['exercises'] = [
            F::slot('bird-dog', 1, 6, 8, 3, 30),
            F::slot('leg-press', 3, 10, 12, 2, 120),
            F::slot('machine-hip-thrust', 3, 8, 12, 2, 90),
            F::slot('lying-leg-curls', 3, 10, 12, 1, 60),
            F::slot('incline-db-press', 3, 8, 12, 2, 90),
            F::slot('lat-pulldown', 3, 8, 12, 2, 90),
            F::slot('standing-calf-raise', 2, 10, 15, 1, 60),
        ];
        self::assertSame(['rower', 'upright-bike', 'rower'], $warmUps([], $draft));

        // No cardio machine: none named (the app says a brisk walk).
        $machines = ['treadmill', 'upright_bike', 'recumbent_bike', 'rower', 'elliptical', 'stair_machine'];
        self::assertSame([null, null, null], $warmUps(['equipment' => array_values(array_diff(F::answers()['equipment'], $machines))]));
    }

    public function testABrokenProgramGetsOneRepairRound(): void
    {
        $browser = $this->ready();
        $broken = F::program();
        $broken['sessions'][0]['exercises'][1]['sets'] = 8;
        $this->claude->queue(FakeClaude::json($broken), FakeClaude::json(F::program()));

        $browser->post('programs');

        self::assertSame('draft', $this->data($browser->get('programs/current'))['program']['status']);
        self::assertCount(2, $this->claude->requests);
        $repair = $this->sent(1);
        self::assertSame('program_repair', $repair->purpose);
        self::assertCount(3, $repair->messages);
        // Claude's own answer goes back as it came, then the problems.
        self::assertSame('assistant', $repair->messages[1]['role']);
        self::assertSame([['type' => 'text', 'text' => json_encode($broken)]], $repair->messages[1]['content']);
        self::assertStringContainsString('exercise 2 (back-squat): 8 sets; use 1 to 6.', (string) $repair->messages[2]['content']);
        self::assertSame($this->sent(0)->system, $repair->system);
        self::assertSame(['program', 'program_repair'], array_column($this->db->all('SELECT purpose FROM ai_calls ORDER BY id'), 'purpose'));
    }

    public function testAProgramStillBrokenAfterRepairFails(): void
    {
        $browser = $this->ready();
        $broken = F::program();
        $broken['sessions'][0]['exercises'][1]['sets'] = 8;
        $this->claude->queue(FakeClaude::json($broken), FakeClaude::json($broken));

        $browser->post('programs');

        $current = $this->data($browser->get('programs/current'));
        self::assertNull($current['program']);
        self::assertSame([
            'code'     => 'invalid',
            'message'  => 'We could not make a program from these answers. Try again, or change an answer.',
            'revision' => false,
        ], $current['failure']);
        $row = $this->db->one('SELECT status, error FROM programs');
        self::assertNotNull($row);
        self::assertSame('failed', $row['status']);
        self::assertStringContainsString('8 sets', (string) $row['error']);
        self::assertCount(2, $this->claude->requests, 'one repair round, no more');
    }

    public function testARefusalFailsWithoutARepair(): void
    {
        $browser = $this->ready();
        $this->claude->queue(FakeClaude::refusal());
        $browser->post('programs');

        self::assertSame('refused', $this->data($browser->get('programs/current'))['failure']['code']);
        self::assertCount(1, $this->claude->requests);
        self::assertSame('refused', $this->db->value('SELECT status FROM ai_calls'));
    }

    public function testACutOffReplyFailsWithoutARepair(): void
    {
        $browser = $this->ready();
        $this->claude->queue(FakeClaude::cutOff());
        $browser->post('programs');

        self::assertSame('invalid', $this->data($browser->get('programs/current'))['failure']['code']);
        self::assertCount(1, $this->claude->requests);
        self::assertSame('cut_off', $this->db->value('SELECT status FROM ai_calls'));
    }

    public function testAnUnreachableCoachFailsWithAPlainMessage(): void
    {
        $browser = $this->ready();
        $this->claude->queue(new ClaudeUnavailable('Connection refused'));
        $browser->post('programs');

        $failure = $this->data($browser->get('programs/current'))['failure'];
        self::assertSame('unavailable', $failure['code']);
        self::assertSame('Your coach could not be reached. Try again in a few minutes.', $failure['message']);
        $call = $this->db->one('SELECT status, error FROM ai_calls');
        self::assertSame(['status' => 'error', 'error' => 'Connection refused'], $call);
    }

    public function testAskingAgainWhileOneIsBeingMadeReturnsTheSameOne(): void
    {
        $browser = $this->ready();
        $browser->runAfterWork = false;
        $first = $this->data($browser->post('programs'))['program']['id'];
        $again = $browser->post('programs');
        self::assertSame(202, $again->status);
        self::assertSame($first, $this->data($again)['program']['id']);
        self::assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM programs'));
        self::assertCount(1, $browser->deferred, 'the second request starts no work');
    }

    public function testProgramsPerDayAreLimited(): void
    {
        $browser = $this->ready();
        for ($i = 0; $i < 8; $i++) {
            $this->claude->queue(FakeClaude::refusal());
            self::assertSame(202, $browser->post('programs')->status);
        }
        $response = $browser->post('programs');
        self::assertSame(429, $response->status);
        self::assertSame('You have asked for several programs today. Try again tomorrow.', $this->data($response)['error']);

        $this->clock->advance('+1 day +1 second');
        $this->claude->queue(FakeClaude::refusal());
        self::assertSame(202, $browser->post('programs')->status);
    }

    public function testAProgramThatTakesTooLongTimesOut(): void
    {
        $browser = $this->ready();
        $browser->runAfterWork = false;
        $browser->post('programs');
        $this->claude->queue(FakeClaude::json(F::program()));

        $this->clock->advance('+16 minutes');
        $current = $this->data($browser->get('programs/current'));
        self::assertNull($current['program']);
        self::assertSame('timed_out', $current['failure']['code']);
        self::assertSame('Making your program took too long. Try again.', $current['failure']['message']);

        // Work that finishes late does not bring it back.
        $browser->runDeferred();
        self::assertSame('failed', $this->db->value('SELECT status FROM programs'));
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM program_sessions'));
    }

    public function testTooFewExercisesIsSaidAtOnce(): void
    {
        $browser = $this->ready();
        $this->rolledBack(function () use ($browser): void {
            $this->db->run("UPDATE exercises SET programmable = 0 WHERE slug NOT IN ('push-up', 'plank', 'bodyweight-squat')");
            $response = $browser->post('programs');
            self::assertSame(400, $response->status);
            self::assertStringStartsWith('There are too few exercises for your equipment', $this->data($response)['error']);
        });
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM programs'));
    }

    public function testAProgramIsOnlyShownToItsOwner(): void
    {
        $browser = $this->ready();
        $this->claude->queue(FakeClaude::json(F::program()));
        $id = $this->data($browser->post('programs'))['program']['id'];
        self::assertSame('draft', $this->data($browser->get("programs/{$id}"))['program']['status']);

        $this->makeUser('alex@example.com', 'another good password', 'Alex');
        $other = $this->browser();
        $other->signIn('alex@example.com', 'another good password');
        self::assertSame(404, $other->get("programs/{$id}")->status);
        self::assertSame(404, $other->post("programs/{$id}/start", ['week' => 'next'])->status);
        self::assertSame(404, $other->post("programs/{$id}/revise", ['note' => 'More arms'])->status);
        self::assertSame(['program' => null, 'failure' => null], $this->data($other->get('programs/current')));
        self::assertSame(404, $browser->get('programs/abc')->status);
        self::assertSame(404, $browser->get('programs/999')->status);
    }

    public function testANewDraftRetiresTheOldOne(): void
    {
        $browser = $this->ready();
        $this->claude->queue(FakeClaude::json(F::program()), FakeClaude::json(F::program()));
        $first = $this->data($browser->post('programs'))['program']['id'];
        $second = $this->data($browser->post('programs'))['program']['id'];

        self::assertSame($second, $this->data($browser->get('programs/current'))['program']['id']);
        self::assertSame('archived', $this->db->value('SELECT status FROM programs WHERE id = ?', [$first]));
        self::assertSame('draft', $this->db->value('SELECT status FROM programs WHERE id = ?', [$second]));
    }

    public function testADraftIsRevisedFromANote(): void
    {
        $browser = $this->ready();
        $this->claude->queue(FakeClaude::json(F::program()));
        $draftId = $this->data($browser->post('programs'))['program']['id'];

        $revised = F::program();
        $revised['sessions'][0]['exercises'][5] = F::slot('cable-lateral-raise', 3, 12, 15, 1, 60);
        $this->claude->queue(FakeClaude::json($revised));
        $response = $browser->post("programs/{$draftId}/revise", ['note' => '  Cables instead of dumbbells for raises, please.  ']);
        self::assertSame(202, $response->status);
        $newId = $this->data($response)['program']['id'];

        $program = $this->data($browser->get('programs/current'))['program'];
        self::assertSame($newId, $program['id']);
        self::assertSame('draft', $program['status']);
        self::assertSame($draftId, $program['revises_id']);
        self::assertSame('Cables instead of dumbbells for raises, please.', $program['revision_note']);
        self::assertSame('cable-lateral-raise', $program['sessions'][0]['slots'][5]['exercise']['slug']);
        self::assertSame('archived', $this->db->value('SELECT status FROM programs WHERE id = ?', [$draftId]));

        $request = $this->sent(1);
        self::assertSame('program_revision', $request->purpose);
        $message = (string) $request->messages[0]['content'];
        self::assertStringContainsString('<current_program>', $message);
        self::assertStringContainsString('"exercise": "db-lateral-raise"', $message);
        self::assertStringContainsString("<change_request>\nCables instead of dumbbells for raises, please.\n</change_request>", $message);
    }

    public function testAFailedRevisionKeepsTheDraft(): void
    {
        $browser = $this->ready();
        $this->claude->queue(FakeClaude::json(F::program()));
        $draftId = $this->data($browser->post('programs'))['program']['id'];

        $this->claude->queue(FakeClaude::refusal());
        $browser->post("programs/{$draftId}/revise", ['note' => 'Something odd']);

        $current = $this->data($browser->get('programs/current'));
        self::assertSame($draftId, $current['program']['id']);
        self::assertSame('draft', $current['program']['status']);
        self::assertSame([
            'code'     => 'refused',
            'message'  => 'We could not revise your program from that note. Try again, or say it differently.',
            'revision' => true,
        ], $current['failure']);
    }

    public function testARevisionNeedsANoteAndADraft(): void
    {
        $browser = $this->ready();
        $this->claude->queue(FakeClaude::json(F::program()));
        $id = $this->data($browser->post('programs'))['program']['id'];

        foreach ([[], ['note' => '   '], ['note' => str_repeat('x', 501)], ['note' => 42]] as $body) {
            $response = $browser->post("programs/{$id}/revise", $body);
            self::assertSame(400, $response->status);
            self::assertSame('Say what should change, in up to 500 characters.', $this->data($response)['error']);
        }

        $browser->post("programs/{$id}/start", ['week' => 'next']);
        $response = $browser->post("programs/{$id}/revise", ['note' => 'More arms']);
        self::assertSame(400, $response->status);
        self::assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM programs'));
    }

    public function testADraftStartsOnAMonday(): void
    {
        $browser = $this->ready();
        $this->claude->queue(FakeClaude::json(F::program()));
        $id = $this->data($browser->post('programs'))['program']['id'];

        // The clock says Monday 4 January 2027, noon UTC.
        $response = $browser->post("programs/{$id}/start", ['week' => 'next']);
        self::assertSame(200, $response->status);
        $program = $this->data($response)['program'];
        self::assertSame('active', $program['status']);
        self::assertSame('2027-01-11', $program['start_date']);
        self::assertSame('2027-01-04T12:00:00Z', $program['started_at']);
        self::assertSame(['2027-01-11', '2027-01-18', '2027-01-25', '2027-02-01'], array_column($program['weeks'], 'starts_on'));
        self::assertSame(['2027-01-11', '2027-01-13', '2027-01-15'], array_column($program['weeks'][0]['days'], 'date'));
        self::assertSame('active', $this->data($browser->get('programs/current'))['program']['status']);

        $response = $browser->post("programs/{$id}/start", ['week' => 'next']);
        self::assertSame(400, $response->status, 'already started');
    }

    public function testThisWeekFollowsThePersonsTimeZone(): void
    {
        $browser = $this->ready();
        $browser->put('account', ['timezone' => 'Europe/Berlin']);
        $this->claude->queue(FakeClaude::json(F::program()));
        $id = $this->data($browser->post('programs'))['program']['id'];

        // Sunday 23:30 in UTC is already Monday in Berlin.
        $this->clock->advance('+6 days +11 hours +30 minutes');
        $program = $this->data($browser->post("programs/{$id}/start", ['week' => 'this']))['program'];
        self::assertSame('2027-01-11', $program['start_date']);
    }

    public function testStartingAProgramRetiresTheOneBefore(): void
    {
        $browser = $this->ready();
        $this->claude->queue(FakeClaude::json(F::program()), FakeClaude::json(F::program()));
        $first = $this->data($browser->post('programs'))['program']['id'];
        $browser->post("programs/{$first}/start", ['week' => 'this']);

        // A new draft while one is active: the draft is what the person sees next.
        $second = $this->data($browser->post('programs'))['program']['id'];
        self::assertSame($second, $this->data($browser->get('programs/current'))['program']['id']);
        self::assertSame('active', $this->db->value('SELECT status FROM programs WHERE id = ?', [$first]));

        self::assertSame(400, $browser->post("programs/{$second}/start", ['week' => 'tomorrow'])->status);
        $browser->post("programs/{$second}/start", ['week' => 'next']);
        self::assertSame('archived', $this->db->value('SELECT status FROM programs WHERE id = ?', [$first]));
        self::assertSame('active', $this->db->value('SELECT status FROM programs WHERE id = ?', [$second]));
    }

    public function testAnExerciseCanBeLookedUp(): void
    {
        $browser = $this->signedIn();
        $exercise = $this->data($browser->get('exercises/back-squat'))['exercise'];
        self::assertSame('Back Squat', $exercise['name']);
        self::assertSame(['value' => 'quadriceps', 'label' => 'Quadriceps'], $exercise['primary_muscle']);
        self::assertContains(['value' => 'lower_back', 'label' => 'Lower back'], $exercise['secondary_muscles']);
        self::assertContains(['value' => 'rack', 'label' => 'Squat rack'], $exercise['equipment']);
        self::assertNotSame([], $exercise['instructions']);
        self::assertIsArray($exercise['cues']);
        self::assertTrue($exercise['programmable']);

        $response = $browser->get('exercises/moon-squat');
        self::assertSame(404, $response->status);
        self::assertSame('That exercise was not found.', $this->data($response)['error']);
    }

    private function signedIn(): TestClient
    {
        $this->makeUser();
        $browser = $this->browser();
        $browser->signIn('sam@example.com', 'correct horse battery');
        return $browser;
    }

    /**
     * Signed in, with the quiz finished.
     *
     * @param array<string, mixed> $answers
     */
    private function ready(array $answers = []): TestClient
    {
        $browser = $this->signedIn();
        $response = $browser->put('quiz', ['answers' => F::answers($answers)]);
        self::assertTrue($this->data($response)['complete'], (string) $response->body);
        return $browser;
    }

    /**
     * A program made from these answers and this draft, as programs/current returns it.
     *
     * @param array<string, mixed> $answers
     * @param array<string, mixed>|null $draft
     * @return array<string, mixed>
     */
    private function made(array $answers, ?array $draft = null): array
    {
        $browser = $this->ready($answers);
        $this->claude->queue(FakeClaude::json($draft ?? F::program()));
        $browser->post('programs');
        $program = $this->data($browser->get('programs/current'))['program'];
        self::assertIsArray($program);
        self::assertSame('draft', $program['status'], (string) json_encode($program));
        /** @var array<string, mixed> $program */
        return $program;
    }

    /**
     * One field of the first slot with this exercise, in each of the four weeks.
     *
     * @param array<string, mixed> $program
     * @return list<mixed>
     */
    private function each(array $program, string $slug, string $field): array
    {
        /** @var list<array{slots: list<array{id: int, exercise: array{slug: string}}>}> $sessions */
        $sessions = $program['sessions'];
        $slots = array_merge(...array_column($sessions, 'slots'));
        $slot = array_values(array_filter($slots, static fn(array $s): bool => $s['exercise']['slug'] === $slug))[0] ?? null;
        self::assertNotNull($slot, "No {$slug} in the program.");
        /** @var list<array{targets: list<array<string, mixed>>}> $weeks */
        $weeks = $program['weeks'];
        return array_map(static fn(array $week): mixed => array_column($week['targets'], null, 'slot_id')[$slot['id']][$field] ?? null, $weeks);
    }

    /** The request Claude was sent $n-th, from 0. */
    private function sent(int $n): ClaudeRequest
    {
        $request = $this->claude->requests[$n] ?? null;
        self::assertNotNull($request, "No request {$n} was sent.");
        return $request;
    }

    /** @return array<string, mixed> */
    private function data(Response $response): array
    {
        $data = $response->data();
        self::assertIsArray($data, $response->body);
        /** @var array<string, mixed> $data */
        return $data;
    }
}
