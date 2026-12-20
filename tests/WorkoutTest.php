<?php

declare(strict_types=1);

namespace Yoked\Tests;

use Yoked\Http\Response;
use Yoked\Tests\Support\FakeClaude;
use Yoked\Tests\Support\ProgramFixtures as F;
use Yoked\Tests\Support\TestCase;
use Yoked\Tests\Support\TestClient;
use Yoked\Workouts\Sync;

/**
 * Gym mode on the server: the gym data, syncing changes from the phone, workouts and history.
 *
 * The clock starts at Monday 4 January 2027, noon UTC, and the program starts that day, so its
 * three sessions fall on Monday, Wednesday and Friday of week 1.
 */
final class WorkoutTest extends TestCase
{
    private TestClient $browser;
    /** @var array<string, mixed> */
    private array $program;

    public function testTheGymHasNothingBeforeAProgramStarts(): void
    {
        $this->makeUser();
        $browser = $this->browser();
        $browser->signIn('sam@example.com', 'correct horse battery');

        $gym = $this->data($browser->get('gym'));
        self::assertSame('2027-01-04', $gym['today']);
        self::assertNull($gym['program']);
        self::assertNull($gym['week']);
        self::assertSame([], $gym['open']);
        self::assertStringContainsString('"exercises":{}', $browser->get('gym')->body, 'an object, even when empty');

        $signedOut = $this->browser();
        $signedOut->get('session');
        self::assertSame(401, $signedOut->get('gym')->status);
    }

    public function testTheGymHasTheWeekAndEverythingToTrainWith(): void
    {
        $this->started();
        $gym = $this->data($this->browser->get('gym'));

        self::assertSame('2027-01-04', $gym['today']);
        self::assertSame(1, $gym['week']);
        self::assertSame('kg', $gym['units']);
        self::assertSame($this->program['id'], $gym['program']['id']);
        self::assertSame([], $gym['open']);

        $exercises = $gym['exercises'];
        self::assertSame(['weight_reps', 'total'], [$exercises['back-squat']['kind'], $exercises['back-squat']['weight']]);
        self::assertSame(['weight_reps', 'one_dumbbell'], [$exercises['db-lateral-raise']['kind'], $exercises['db-lateral-raise']['weight']]);
        self::assertSame(['weight_reps', 'machine'], [$exercises['leg-press']['kind'], $exercises['leg-press']['weight']]);
        self::assertSame(['reps', null], [$exercises['dead-bug']['kind'], $exercises['dead-bug']['weight']]);
        self::assertSame(['hold', null], [$exercises['plank']['kind'], $exercises['plank']['weight']]);
        self::assertNotSame([], $exercises['back-squat']['cues'], 'cues are there for training offline');
        self::assertNotSame([], $exercises['back-squat']['instructions']);
        self::assertSame('Back Squat', $exercises['back-squat']['name']);
        // The warm-up machine's steps too, for its sheet with no signal.
        self::assertSame('rower', $gym['program']['sessions'][0]['warm_up']['slug']);
        self::assertNotSame([], $exercises['rower']['instructions']);

        // The week moves on with the calendar, and ends after four.
        $this->clock->advance('+7 days');
        self::assertSame(2, $this->data($this->browser->get('gym'))['week']);
        $this->clock->advance('+21 days');
        self::assertNull($this->data($this->browser->get('gym'))['week']);
    }

    public function testTheWeekFollowsThePersonsTimeZone(): void
    {
        $this->started();
        $this->browser->put('account', ['timezone' => 'Pacific/Auckland']);
        // Sunday 10 January, 12:00 UTC, is already Monday in Auckland.
        $this->clock->advance('+6 days');
        $gym = $this->data($this->browser->get('gym'));
        self::assertSame('2027-01-11', $gym['today']);
        self::assertSame(2, $gym['week']);
    }

    public function testAWorkoutAndItsSetsAreSavedOnceHoweverOftenTheyAreSent(): void
    {
        $this->started();
        $workout = self::uuid();
        $set = self::uuid();
        $squat = $this->slot(0, 'back-squat');
        $changes = [
            $this->start($workout, 0),
            $this->setChange($set, $workout, $squat, 1, ['weight' => 60, 'unit' => 'kg', 'reps' => 10]),
        ];

        self::assertSame([
            ['id' => $workout, 'status' => 'saved'],
            ['id' => $set, 'status' => 'saved'],
        ], $this->sync($changes));
        self::assertSame([
            ['id' => $workout, 'status' => 'saved'],
            ['id' => $set, 'status' => 'saved'],
        ], $this->sync($changes), 'sent again');
        self::assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM workouts'));
        self::assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM workout_sets'));

        $saved = $this->data($this->browser->get("workouts/{$workout}"))['workout'];
        self::assertSame('open', $saved['status']);
        self::assertSame('2027-01-04', $saved['done_on']);
        self::assertSame(1, $saved['week']);
        self::assertSame('2027-01-04T12:00:00.000Z', $saved['started_at']);
        self::assertSame('Full body: squat and bench', $saved['session_name']);
        self::assertCount(1, $saved['sets']);
        self::assertSame(['id' => $set, 'workout' => $workout, 'slot_id' => $squat, 'set' => 1, 'weight' => 60, 'unit' => 'kg',
            'band' => null, 'reps' => 10, 'seconds' => null, 'metres' => null, 'rir' => null,
            'logged_at' => '2027-01-04T12:00:00.000Z', 'best' => false], $saved['sets'][0]);

        // The open workout comes with the gym data, and the week shows it being done.
        $gym = $this->data($this->browser->get('gym'));
        self::assertSame([$workout], array_column($gym['open'], 'id'));
        $day = $this->data($this->browser->get('programs/current'))['program']['weeks'][0]['days'][0];
        self::assertSame(['id' => $workout, 'status' => 'open', 'done_on' => '2027-01-04', 'started_at' => '2027-01-04T12:00:00.000Z',
            'finished_at' => null, 'sets' => 1], $day['workout']);
        self::assertNull($this->data($this->browser->get('programs/current'))['program']['weeks'][0]['days'][1]['workout']);
    }

    public function testAnOlderChangeNeverOverwritesANewerOne(): void
    {
        $this->started();
        $workout = self::uuid();
        $set = self::uuid();
        $squat = $this->slot(0, 'back-squat');
        $this->sync([$this->start($workout, 0)]);

        $this->sync([$this->setChange($set, $workout, $squat, 1, ['weight' => 60, 'unit' => 'kg', 'reps' => 8], '2027-01-04T11:59:00.000Z')]);
        // An earlier edit, arriving late from another phone, is ignored but still "saved".
        $results = $this->sync([$this->setChange($set, $workout, $squat, 1, ['weight' => 60, 'unit' => 'kg', 'reps' => 10], '2027-01-04T11:58:00.000Z')]);
        self::assertSame('saved', $results[0]['status']);
        self::assertSame(8, (int) $this->db->value('SELECT reps FROM workout_sets'));

        $this->sync([$this->setChange($set, $workout, $squat, 1, ['weight' => 62.5, 'unit' => 'kg', 'reps' => 9], '2027-01-04T11:59:30.000Z')]);
        self::assertSame(['62.50', 9], [$this->db->value('SELECT weight FROM workout_sets'), (int) $this->db->value('SELECT reps FROM workout_sets')]);
    }

    public function testAPhoneWhoseClockRunsFastCannotLockOutItsLaterChanges(): void
    {
        $this->started();
        $workout = self::uuid();
        $set = self::uuid();
        $squat = $this->slot(0, 'back-squat');
        $this->sync([$this->start($workout, 0)]);

        // An hour ahead of the server: stored as the server's now.
        $this->sync([$this->setChange($set, $workout, $squat, 1, ['weight' => 60, 'unit' => 'kg', 'reps' => 8], '2027-01-04T13:00:00.000Z')]);
        self::assertSame('2027-01-04 12:00:00.000', $this->db->value('SELECT changed_at FROM workout_sets'));

        $this->clock->advance('+1 minute');
        $this->sync([$this->setChange($set, $workout, $squat, 1, ['weight' => 60, 'unit' => 'kg', 'reps' => 9], '2027-01-04T13:01:00.000Z')]);
        self::assertSame(9, (int) $this->db->value('SELECT reps FROM workout_sets'));
    }

    public function testARemovedSetStaysRemoved(): void
    {
        $this->started();
        $workout = self::uuid();
        $set = self::uuid();
        $squat = $this->slot(0, 'back-squat');
        $this->sync([
            $this->start($workout, 0),
            $this->setChange($set, $workout, $squat, 1, ['weight' => 60, 'unit' => 'kg', 'reps' => 8], '2027-01-04T11:50:00.000Z'),
            ['type' => 'remove', 'id' => $set, 'at' => '2027-01-04T11:51:00.000Z'],
        ]);
        self::assertSame([], $this->data($this->browser->get("workouts/{$workout}"))['workout']['sets']);

        // A newer edit of it, from another phone, does not bring it back.
        $results = $this->sync([$this->setChange($set, $workout, $squat, 1, ['weight' => 60, 'unit' => 'kg', 'reps' => 9], '2027-01-04T11:55:00.000Z')]);
        self::assertSame('saved', $results[0]['status']);
        self::assertSame([], $this->data($this->browser->get("workouts/{$workout}"))['workout']['sets']);
        self::assertSame(8, (int) $this->db->value('SELECT reps FROM workout_sets'));

        // Removing a set the server never had is nothing to do.
        self::assertSame('saved', $this->sync([['type' => 'remove', 'id' => self::uuid(), 'at' => '2027-01-04T11:55:00.000Z']])[0]['status']);
    }

    public function testEveryChangeIsChecked(): void
    {
        $this->started();
        $workout = self::uuid();
        $squat = $this->slot(0, 'back-squat');
        $deadBug = $this->slot(0, 'dead-bug');
        $plank = $this->slot(2, 'plank');
        $this->sync([$this->start($workout, 0)]);
        $set = fn(int $slot, array $values, int $number = 1): array => $this->setChange(self::uuid(), $workout, $slot, $number, $values);

        $refused = $this->errors([
            ['type' => 'start', 'id' => 'not-a-uuid', 'at' => '2027-01-04T12:00:00Z'],
            ['type' => 'start', 'id' => self::uuid(), 'at' => 'yesterday'],
            ['type' => 'start', 'id' => self::uuid(), 'at' => '2027-02-30T12:00:00Z'],
            ['type' => 'jump', 'id' => self::uuid(), 'at' => '2027-01-04T12:00:00Z'],
            'a string',
            [...$this->start(self::uuid(), 0), 'week' => 5],
            [...$this->start(self::uuid(), 0), 'date' => '2027-13-01'],
            [...$this->start(self::uuid(), 0), 'session_id' => 999999],
            $set($squat, ['reps' => 10]),
            $set($squat, ['weight' => 60, 'reps' => 10]),
            $set($squat, ['weight' => 1501, 'unit' => 'lb', 'reps' => 10]),
            $set($squat, ['weight' => 700.5, 'unit' => 'kg', 'reps' => 10]),
            $set($squat, ['weight' => 52.333, 'unit' => 'kg', 'reps' => 10]),
            $set($squat, ['weight' => 60, 'unit' => 'kg', 'reps' => 101]),
            $set($squat, ['weight' => 60, 'unit' => 'kg', 'reps' => 10, 'rir' => 5]),
            $set($squat, ['weight' => 60, 'unit' => 'kg', 'reps' => 10, 'seconds' => 30]),
            $set($deadBug, ['weight' => 10, 'unit' => 'kg', 'reps' => 8]),
            $set($plank, ['seconds' => 30]),
            $set($squat, ['weight' => 60, 'unit' => 'kg', 'reps' => 10], 21),
            $this->setChange(self::uuid(), self::uuid(), $squat, 1, ['weight' => 60, 'unit' => 'kg', 'reps' => 10]),
            [...$set($squat, ['weight' => 60, 'unit' => 'kg', 'reps' => 10]), 'logged_at' => null],
            ['type' => 'finish', 'id' => $workout, 'at' => '2027-01-04T12:00:00Z', 'note' => str_repeat('x', 501)],
            ['type' => 'finish', 'id' => self::uuid(), 'at' => '2027-01-04T12:00:00Z'],
        ]);
        self::assertSame([
            'A change needs an id.',
            'A change needs the time it was made.',
            'A change needs the time it was made.',
            'That kind of change is not known.',
            'A change must be an object.',
            'A workout needs its session, its week (1 to 4) and the date.',
            'A workout needs its session, its week (1 to 4) and the date.',
            'That session is not in a program you have started.',
            'Say whether the weight is in lb or kg.',
            'Say whether the weight is in lb or kg.',
            'Enter a weight from 0 to 1500 lb, with at most two decimals.',
            'Enter a weight from 0 to 700 kg, with at most two decimals.',
            'Enter a weight from 0 to 700 kg, with at most two decimals.',
            'Enter the reps, from 0 to 100.',
            'Reps left is 0, 1, 2, 3 or 4 or more.',
            'This exercise does not record a time.',
            'This exercise does not record a weight.',
            "That exercise is not in this workout's session.",
            'A set number is from 1 to 20.',
            'The workout for this set was not saved, so the set could not be.',
            'A set needs the time it was logged.',
            'Keep the note to 500 characters.',
            'That workout was not saved, so it cannot be finished.',
        ], $refused);
        self::assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM workouts'));
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM workout_sets'));

        // Good ones of each kind are kept, reps left included.
        $ok = $this->sync([
            $set($deadBug, ['reps' => 8, 'rir' => 3]),
            $set($squat, ['weight' => 135, 'unit' => 'lb', 'reps' => 0]),
            $set($squat, ['weight' => 52.25, 'unit' => 'kg', 'reps' => 10], 2),
        ]);
        self::assertSame(['saved', 'saved', 'saved'], array_column($ok, 'status'));
    }

    public function testASessionCanOnlyBeLoggedByItsOwner(): void
    {
        $this->started();
        $workout = self::uuid();
        $set = self::uuid();
        $squat = $this->slot(0, 'back-squat');
        $this->sync([$this->start($workout, 0), $this->setChange($set, $workout, $squat, 1, ['weight' => 60, 'unit' => 'kg', 'reps' => 8])]);

        $this->makeUser('alex@example.com', 'another good passphrase', 'Alex');
        $other = $this->browser();
        $other->signIn('alex@example.com', 'another good passphrase');
        $results = $this->data($other->post('sync', ['changes' => [
            $this->start(self::uuid(), 0),
            $this->start($workout, 0),
            $this->setChange(self::uuid(), $workout, $squat, 2, ['weight' => 60, 'unit' => 'kg', 'reps' => 8]),
            $this->setChange($set, $workout, $squat, 1, ['weight' => 99, 'unit' => 'kg', 'reps' => 8], '2027-01-04T12:00:00.000Z'),
            ['type' => 'remove', 'id' => $set, 'at' => '2027-01-04T12:00:00Z'],
            ['type' => 'finish', 'id' => $workout, 'at' => '2027-01-04T12:00:00Z'],
        ]]))['results'];
        self::assertSame([
            'That session is not in a program you have started.',
            'That was not saved: it belongs to another account.',
            'The workout for this set was not saved, so the set could not be.',
            'The workout for this set was not saved, so the set could not be.',
            'That was not saved: it belongs to another account.',
            'That was not saved: it belongs to another account.',
        ], array_column($results, 'error'));
        self::assertSame(404, $other->get("workouts/{$workout}")->status);
        self::assertSame('60.00', $this->db->value('SELECT weight FROM workout_sets'));
        self::assertSame('open', $this->db->value('SELECT status FROM workouts'));

        // A phone says whose changes it is sending: changes made by Sam, sent while Alex is
        // signed in on that phone, are turned away whole and wait for Sam.
        $sam = (int) $this->db->value("SELECT id FROM users WHERE email = 'sam@example.com'");
        $alex = (int) $this->db->value("SELECT id FROM users WHERE email = 'alex@example.com'");
        $wrong = $other->post('sync', ['account' => $sam, 'changes' => [$this->start(self::uuid(), 0)]]);
        self::assertSame(409, $wrong->status);
        self::assertSame(
            ['These changes were made by another account. Sign in to that account to send them.', true],
            [$this->data($wrong)['error'], $this->data($wrong)['other_account']],
        );
        self::assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM workouts'));
        self::assertSame(200, $other->post('sync', ['account' => $alex, 'changes' => []])->status);
    }

    public function testTheBonusSessionBelongsToItsOneWeek(): void
    {
        $this->started();
        $this->db->run('UPDATE program_sessions SET only_week = 3 WHERE id = ?', [$this->program['sessions'][2]['id']]);
        $start = $this->start(self::uuid(), 2);
        self::assertSame(['That session is in week 3 only.'], $this->errors([$start]));
        self::assertSame('saved', $this->sync([[...$start, 'week' => 3]])[0]['status']);
    }

    public function testSyncTakesAListOfChanges(): void
    {
        $this->started();
        self::assertSame(400, $this->browser->post('sync', ['changes' => 'all of them'])->status);
        self::assertSame(400, $this->browser->post('sync', ['changes' => ['a' => 1]])->status);
        $tooMany = array_fill(0, Sync::MAX_CHANGES + 1, ['type' => 'remove', 'id' => self::uuid(), 'at' => '2027-01-04T12:00:00Z']);
        $response = $this->browser->post('sync', ['changes' => $tooMany]);
        self::assertSame(400, $response->status);
        self::assertSame('Send at most 200 changes at a time.', $this->data($response)['error']);
        $signedOut = $this->browser();
        $signedOut->get('session');
        self::assertSame(401, $signedOut->post('sync', ['changes' => []])->status);
    }

    public function testFinishingAWorkoutKeepsItsNote(): void
    {
        $this->started();
        $workout = self::uuid();
        $this->sync([
            $this->start($workout, 0, '2027-01-04T11:00:00.000Z'),
            ['type' => 'finish', 'id' => $workout, 'at' => '2027-01-04T11:59:00.000Z', 'note' => '  Squats felt heavy.  '],
        ]);
        $saved = $this->data($this->browser->get("workouts/{$workout}"))['workout'];
        self::assertSame(['finished', '2027-01-04T11:59:00.000Z', 'Squats felt heavy.', false],
            [$saved['status'], $saved['finished_at'], $saved['note'], $saved['auto_finished']]);

        // A newer finish changes the note and keeps the time; an older one changes nothing.
        $this->sync([['type' => 'finish', 'id' => $workout, 'at' => '2027-01-04T12:00:00.000Z', 'note' => 'Squats felt heavy; benches fine.']]);
        $this->sync([['type' => 'finish', 'id' => $workout, 'at' => '2027-01-04T11:58:00.000Z', 'note' => 'Old note']]);
        $saved = $this->data($this->browser->get("workouts/{$workout}"))['workout'];
        self::assertSame(['2027-01-04T11:59:00.000Z', 'Squats felt heavy; benches fine.'], [$saved['finished_at'], $saved['note']]);

        $day = $this->data($this->browser->get('programs/current'))['program']['weeks'][0]['days'][0];
        self::assertSame('finished', $day['workout']['status']);
    }

    public function testAnOpenWorkoutFinishesByItselfFourHoursAfterItsLastChange(): void
    {
        $this->started();
        $workout = self::uuid();
        $squat = $this->slot(0, 'back-squat');
        $this->sync([
            $this->start($workout, 0, '2027-01-04T11:00:00.000Z'),
            $this->setChange(self::uuid(), $workout, $squat, 1, ['weight' => 60, 'unit' => 'kg', 'reps' => 8], '2027-01-04T11:30:00.000Z'),
        ]);

        $this->clock->advance('+3 hours +29 minutes');
        self::assertCount(1, $this->data($this->browser->get('gym'))['open']);
        $this->clock->advance('+2 minutes');
        self::assertSame([], $this->data($this->browser->get('gym'))['open']);
        $saved = $this->data($this->browser->get("workouts/{$workout}"))['workout'];
        self::assertSame(['finished', true, '2027-01-04T11:30:00.000Z'], [$saved['status'], $saved['auto_finished'], $saved['finished_at']]);

        // The phone was offline: a set logged later arrives, and the workout ends with it.
        $this->sync([$this->setChange(self::uuid(), $workout, $squat, 2, ['weight' => 60, 'unit' => 'kg', 'reps' => 8], '2027-01-04T11:40:00.000Z')]);
        self::assertSame('2027-01-04T11:40:00.000Z', $this->data($this->browser->get("workouts/{$workout}"))['workout']['finished_at']);

        // Then the person's own finish replaces the server's guess.
        $this->sync([['type' => 'finish', 'id' => $workout, 'at' => '2027-01-04T11:45:00.000Z', 'note' => 'Done.']]);
        $saved = $this->data($this->browser->get("workouts/{$workout}"))['workout'];
        self::assertSame([false, '2027-01-04T11:45:00.000Z', 'Done.'], [$saved['auto_finished'], $saved['finished_at'], $saved['note']]);
    }

    public function testLastTimeComesFromTheSlotOrElseTheExercise(): void
    {
        $this->started();
        $squat = $this->slot(0, 'back-squat');
        $deadBugA = $this->slot(0, 'dead-bug');
        $deadBugC = $this->slot(2, 'dead-bug');
        $monday = self::uuid();
        $this->sync([
            $this->start($monday, 0),
            $this->setChange(self::uuid(), $monday, $deadBugA, 1, ['reps' => 8]),
            $this->setChange(self::uuid(), $monday, $squat, 2, ['weight' => 60, 'unit' => 'kg', 'reps' => 9], '2027-01-04T11:58:00.000Z'),
            $this->setChange(self::uuid(), $monday, $squat, 1, ['weight' => 60, 'unit' => 'kg', 'reps' => 10], '2027-01-04T11:57:00.000Z'),
        ]);

        // An open workout is not "last time" yet.
        self::assertArrayNotHasKey((string) $squat, $this->data($this->browser->get('gym'))['last']);

        $this->sync([['type' => 'finish', 'id' => $monday, 'at' => '2027-01-04T12:00:00.000Z']]);
        $last = $this->data($this->browser->get('gym'))['last'];
        self::assertSame($monday, $last[(string) $squat]['workout']);
        self::assertSame('2027-01-04', $last[(string) $squat]['date']);
        self::assertSame('slot', $last[(string) $squat]['source']);
        self::assertSame([[60, 10], [60, 9]], array_map(static fn(array $s): array => [$s['weight'], $s['reps']], $last[(string) $squat]['sets']));
        // Session C's dead bug has never been done, but session A's has.
        self::assertSame('exercise', $last[(string) $deadBugC]['source']);
        self::assertSame(8, $last[(string) $deadBugC]['sets'][0]['reps']);
    }

    public function testABestBeatsEverySetBeforeIt(): void
    {
        $this->started();
        $squat = $this->slot(0, 'back-squat');
        $first = self::uuid();
        $this->sync([
            $this->start($first, 0, '2027-01-04T11:00:00.000Z'),
            $this->setChange(self::uuid(), $first, $squat, 1, ['weight' => 60, 'unit' => 'kg', 'reps' => 10], '2027-01-04T11:01:00.000Z'),
            $this->setChange(self::uuid(), $first, $squat, 2, ['weight' => 65, 'unit' => 'kg', 'reps' => 8], '2027-01-04T11:02:00.000Z'),
            $this->setChange(self::uuid(), $first, $squat, 3, ['weight' => 60, 'unit' => 'kg', 'reps' => 9], '2027-01-04T11:03:00.000Z'),
            ['type' => 'finish', 'id' => $first, 'at' => '2027-01-04T11:10:00.000Z'],
        ]);
        // The first set has nothing to beat; the second lifts more; the third beats neither.
        $sets = $this->data($this->browser->get("workouts/{$first}"))['workout']['sets'];
        self::assertSame([false, true, false], array_column($sets, 'best'));

        $gym = $this->data($this->browser->get('gym'));
        self::assertSame([[60, 10], [65, 8]], array_map(static fn(array $s): array => [$s['weight'], $s['reps']], $gym['bests']['back-squat']));

        // Next week, in pounds: 145 lb is about 65.8 kg, so 145 x 8 beats 65 x 8; 140 x 8 (63.5 kg) does not.
        $this->clock->advance('+7 days');
        $second = self::uuid();
        $this->sync([
            $this->start($second, 0, '2027-01-11T11:00:00.000Z', 2),
            $this->setChange(self::uuid(), $second, $squat, 1, ['weight' => 140, 'unit' => 'lb', 'reps' => 8], '2027-01-11T11:01:00.000Z'),
            $this->setChange(self::uuid(), $second, $squat, 2, ['weight' => 145, 'unit' => 'lb', 'reps' => 8], '2027-01-11T11:02:00.000Z'),
            $this->setChange(self::uuid(), $second, $squat, 3, ['weight' => 0, 'unit' => 'lb', 'reps' => 0], '2027-01-11T11:03:00.000Z'),
        ]);
        $sets = $this->data($this->browser->get("workouts/{$second}"))['workout']['sets'];
        self::assertSame([false, true, false], array_column($sets, 'best'));

        $history = $this->data($this->browser->get('exercises/back-squat/history'));
        self::assertSame(['slug' => 'back-squat', 'name' => 'Back Squat', 'kind' => 'weight_reps', 'weight' => 'total'], $history['exercise']);
        self::assertSame([$second, $first], array_column($history['workouts'], 'id'));
        self::assertSame([1, 2, 3], array_column($history['workouts'][1]['sets'], 'set'));
        self::assertSame([145, 'lb', 8], [$history['best']['weight'], $history['best']['unit'], $history['best']['reps']]);
        self::assertSame(404, $this->browser->get('exercises/moon-squat/history')->status);
    }

    public function testAProgramCanBeRunAgainOnceItsFourWeeksAreOver(): void
    {
        $this->started();
        $id = $this->program['id'];
        $squat = $this->slot(0, 'back-squat');
        $workout = self::uuid();
        $this->sync([
            $this->start($workout, 0),
            $this->setChange(self::uuid(), $workout, $squat, 1, ['weight' => 80, 'unit' => 'kg', 'reps' => 5]),
            ['type' => 'finish', 'id' => $workout, 'at' => '2027-01-04T12:00:00.000Z'],
        ]);

        // Sunday of week 4 is still the program.
        $this->clock->advance('+27 days');
        $early = $this->browser->post("programs/{$id}/repeat", ['week' => 'next']);
        self::assertSame(400, $early->status);
        self::assertSame('A program can be run again once its four weeks are over.', $this->data($early)['error']);

        $this->clock->advance('+1 day');
        self::assertSame(400, $this->browser->post("programs/{$id}/repeat", ['week' => 'soon'])->status);
        $response = $this->browser->post("programs/{$id}/repeat", ['week' => 'this']);
        self::assertSame(201, $response->status, $response->body);
        $again = $this->data($response)['program'];
        self::assertSame(['active', '2027-02-01'], [$again['status'], $again['start_date']]);
        self::assertNotSame($id, $again['id']);
        self::assertSame($this->program['rationale'], $again['rationale']);
        self::assertSame(array_column($this->program['sessions'], 'name'), array_column($again['sessions'], 'name'));
        $slots = static fn(array $p): array => array_merge(...array_map(static fn(array $s): array => $s['slots'], $p['sessions']));
        self::assertSame(
            array_map(static fn(array $s): array => [$s['exercise']['slug'], $s['sets'], $s['target'], $s['superset']], $slots($this->program)),
            array_map(static fn(array $s): array => [$s['exercise']['slug'], $s['sets'], $s['target'], $s['superset']], $slots($again)),
        );
        self::assertSame([], array_intersect(array_column($slots($this->program), 'id'), array_column($slots($again), 'id')), 'new slot ids');
        self::assertSame('archived', $this->db->value('SELECT status FROM programs WHERE id = ?', [$id]));
        self::assertSame($again['id'], $this->data($this->browser->get('programs/current'))['program']['id']);

        // The weights carry over: last time comes from the first run, through the exercise.
        $gym = $this->data($this->browser->get('gym'));
        self::assertSame(1, $gym['week']);
        $newSquat = $again['sessions'][0]['slots'][array_search($squat, array_column($this->program['sessions'][0]['slots'], 'id'), true)]['id'];
        self::assertSame(['exercise', 80], [$gym['last'][(string) $newSquat]['source'], $gym['last'][(string) $newSquat]['sets'][0]['weight']]);

        // Only the active program, and only your own.
        self::assertSame(400, $this->browser->post("programs/{$id}/repeat", ['week' => 'next'])->status);
        $this->makeUser('alex@example.com', 'another good passphrase', 'Alex');
        $other = $this->browser();
        $other->signIn('alex@example.com', 'another good passphrase');
        self::assertSame(404, $other->post("programs/{$again['id']}/repeat", ['week' => 'next'])->status);
    }

    /** Signed in, with the fixture program started this week. */
    private function started(): void
    {
        $this->makeUser();
        $this->browser = $this->browser();
        $this->browser->signIn('sam@example.com', 'correct horse battery');
        $this->browser->put('quiz', ['answers' => F::answers()]);
        $this->claude->queue(FakeClaude::json(F::program()));
        $id = $this->data($this->browser->post('programs'))['program']['id'];
        $this->program = $this->data($this->browser->post("programs/{$id}/start", ['week' => 'this']))['program'];
        self::assertSame('2027-01-04', $this->program['start_date']);
    }

    /** The id of the slot for $slug in the $session-th session. */
    private function slot(int $session, string $slug): int
    {
        foreach ($this->program['sessions'][$session]['slots'] as $slot) {
            if ($slot['exercise']['slug'] === $slug) {
                return $slot['id'];
            }
        }
        self::fail("No {$slug} in session {$session}.");
    }

    /** @return array<string, mixed> */
    private function start(string $id, int $session, string $at = '2027-01-04T12:00:00.000Z', int $week = 1): array
    {
        return [
            'type'       => 'start',
            'id'         => $id,
            'session_id' => $this->program['sessions'][$session]['id'],
            'week'       => $week,
            'date'       => substr($at, 0, 10),
            'at'         => $at,
        ];
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function setChange(string $id, string $workout, int $slot, int $number, array $values, string $at = '2027-01-04T12:00:00.000Z'): array
    {
        return ['type' => 'set', 'id' => $id, 'workout' => $workout, 'slot_id' => $slot, 'set' => $number,
            ...$values, 'logged_at' => $at, 'at' => $at];
    }

    /**
     * @param list<mixed> $changes
     * @return list<array<string, mixed>>
     */
    private function sync(array $changes): array
    {
        $response = $this->browser->post('sync', ['changes' => $changes]);
        self::assertSame(200, $response->status, $response->body);
        return $this->data($response)['results'];
    }

    /**
     * The reason each change was refused; fails if one was saved.
     *
     * @param list<mixed> $changes
     * @return list<string>
     */
    private function errors(array $changes): array
    {
        $results = $this->sync($changes);
        foreach ($results as $i => $result) {
            self::assertSame('refused', $result['status'], "change {$i} was saved");
        }
        return array_column($results, 'error');
    }

    private static function uuid(): string
    {
        $hex = bin2hex(random_bytes(16));
        return sprintf('%s-%s-4%s-a%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 13, 3), substr($hex, 17, 3), substr($hex, 20, 12));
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
