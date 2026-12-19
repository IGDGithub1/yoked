<?php

declare(strict_types=1);

namespace Yoked\Tests;

use Yoked\Http\Response;
use Yoked\Qa\Demo;
use Yoked\Tests\Support\FakeClaude;
use Yoked\Tests\Support\ProgramFixtures as F;
use Yoked\Tests\Support\TestCase;
use Yoked\Tests\Support\TestClient;

/**
 * The preview on dev: a demo account with a copy of the person's program, already under way.
 *
 * The clock starts at Monday 4 January 2027, noon UTC. Sam's program starts next Monday, the
 * 11th, as the owner's did when the preview was asked for.
 */
final class QaTest extends TestCase
{
    private TestClient $browser;

    public function testThePreviewExistsOnDevOnly(): void
    {
        foreach (['production', 'test'] as $env) {
            $this->makeApp(['env' => $env]);
            $this->db->run('DELETE FROM users');
            $this->planned();
            self::assertSame(404, $this->browser->post('qa/demo', ['stage' => 'week2'])->status, $env);
            self::assertSame(404, $this->browser->post('qa/leave')->status, $env);
            self::assertNull($this->data($this->browser->get('session'))['qa'], $env);
        }
    }

    public function testTheDemoIsACopyOfYourProgramInWeekTwoWithWeekOneLogged(): void
    {
        $this->makeApp(['env' => 'dev']);
        $mine = $this->planned();
        self::assertSame(['demo' => false, 'can_leave' => false], $this->data($this->browser->get('session'))['qa']);

        $response = $this->browser->post('qa/demo', ['stage' => 'week2']);
        self::assertSame(200, $response->status, $response->body);
        $data = $this->data($response);
        self::assertSame(['sam+demo@example.com', 'Sam (demo)'], [$data['user']['email'], $data['user']['display_name']]);
        self::assertSame(['demo' => true, 'can_leave' => true], $data['qa']);

        // The browser is now the demo account, with the copy started last Monday.
        $demo = $this->data($this->browser->get('programs/current'))['program'];
        self::assertSame(['active', '2026-12-28'], [$demo['status'], $demo['start_date']]);
        self::assertNotSame($mine['id'], $demo['id']);
        self::assertSame(array_column($mine['sessions'], 'name'), array_column($demo['sessions'], 'name'));

        // Week 1 is logged: every required session, finished, on its planned day.
        $week1 = $demo['weeks'][0]['days'];
        foreach ($week1 as $day) {
            $session = $demo['sessions'][array_search($day['session_id'], array_column($demo['sessions'], 'id'), true)];
            if ($session['optional']) {
                self::assertNull($day['workout']);
                continue;
            }
            self::assertSame('finished', $day['workout']['status'], $session['name']);
            self::assertSame($day['date'], $day['workout']['done_on']);
            self::assertGreaterThan(0, $day['workout']['sets']);
        }
        self::assertNull($demo['weeks'][1]['days'][0]['workout'], 'week 2 is still to do');

        $gym = $this->data($this->browser->get('gym'));
        self::assertSame(2, $gym['week']);
        $squat = (string) self::slot($demo, 'back-squat');
        self::assertSame('slot', $gym['last'][$squat]['source']);
        self::assertSame(['weight' => 30, 'unit' => 'kg'], array_intersect_key($gym['last'][$squat]['sets'][0], ['weight' => 0, 'unit' => 0]));

        // With your quiz answers, so the app opens at the program, not the quiz, and your profile.
        self::assertSame(F::answers()['goal'], $this->data($this->browser->get('quiz'))['answers']['goal']);
        $profile = $this->data($this->browser->get('profile'));
        self::assertSame(['units' => 'kg', 'sex' => 'female', 'weight' => 70.5], $profile['answers']);

        // Your own account is untouched, and the way back leads to it.
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM workouts w JOIN programs p ON p.id = w.program_id WHERE p.id = ?', [$mine['id']]));
        self::assertSame(['active', '2027-01-11'], [
            $this->db->value('SELECT status FROM programs WHERE id = ?', [$mine['id']]),
            $this->db->value('SELECT start_date FROM programs WHERE id = ?', [$mine['id']]),
        ]);
        $back = $this->browser->post('qa/leave');
        self::assertSame(200, $back->status, $back->body);
        self::assertSame('sam@example.com', $this->data($back)['user']['email']);
        self::assertSame($mine['id'], $this->data($this->browser->get('programs/current'))['program']['id']);

        // The demo signs in with your own password, on another phone too.
        $other = $this->browser();
        self::assertSame(200, $other->signIn('sam+demo@example.com', 'correct horse battery')->status);
        self::assertSame(['demo' => true, 'can_leave' => false], $this->data($other->get('session'))['qa']);
        self::assertSame(400, $other->post('qa/leave')->status);
    }

    public function testFourWeeksDoneOffersRunItAgainWithEveryWeekLogged(): void
    {
        $this->makeApp(['env' => 'dev']);
        $this->planned();
        self::assertSame(200, $this->browser->post('qa/demo', ['stage' => 'finished'])->status);

        $demo = $this->data($this->browser->get('programs/current'))['program'];
        self::assertSame('2026-12-07', $demo['start_date']);
        $required = count(array_filter($demo['sessions'], static fn(array $s): bool => !$s['optional']));
        $demoId = (int) $this->db->value("SELECT id FROM users WHERE email = 'sam+demo@example.com'");
        self::assertSame(4 * $required, (int) $this->db->value("SELECT COUNT(*) FROM workouts WHERE user_id = ? AND status = 'finished'", [$demoId]));
        self::assertNull($this->data($this->browser->get('gym'))['week'], 'the four weeks are over');

        // The weights rose a step a week.
        $squat = self::slot($demo, 'back-squat');
        self::assertSame([30.0, 37.5], [
            (float) $this->db->value('SELECT MIN(weight) FROM workout_sets WHERE slot_id = ?', [$squat]),
            (float) $this->db->value('SELECT MAX(weight) FROM workout_sets WHERE slot_id = ?', [$squat]),
        ], 'kg: 2.5 a week, weeks 1 to 4');

        self::assertSame(201, $this->browser->post("programs/{$demo['id']}/repeat", ['week' => 'next'])->status);
    }

    public function testMakingItAgainStartsAfreshFromInsideTheDemo(): void
    {
        $this->makeApp(['env' => 'dev']);
        $this->planned();
        $this->browser->post('qa/demo', ['stage' => 'finished']);
        $response = $this->browser->post('qa/demo', ['stage' => 'week1']);
        self::assertSame(200, $response->status, $response->body);
        self::assertSame(['demo' => true, 'can_leave' => true], $this->data($response)['qa'], 'the way back is kept');

        $demoId = (int) $this->db->value("SELECT id FROM users WHERE email = 'sam+demo@example.com'");
        self::assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM programs WHERE user_id = ?', [$demoId]));
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM workouts WHERE user_id = ?', [$demoId]));
        self::assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM users WHERE email LIKE 'sam+demo%'"));
        $demo = $this->data($this->browser->get('programs/current'))['program'];
        self::assertSame('2027-01-04', $demo['start_date']);
        self::assertSame(1, $this->data($this->browser->get('gym'))['week']);

        self::assertSame('sam@example.com', $this->data($this->browser->post('qa/leave'))['user']['email']);
    }

    public function testOnARestDayTheDemosDaysMoveSoOneFallsToday(): void
    {
        $this->makeApp(['env' => 'dev']);
        $mine = $this->planned();
        $this->clock->advance('+5 days'); // Saturday the 9th: the fixture rests at weekends
        self::assertSame(200, $this->browser->post('qa/demo', ['stage' => 'week1'])->status);

        // Keyed by name: positions follow the days, so the order in the list changes.
        $mineDays = array_column($mine['sessions'], 'weekday', 'name');
        $first = array_values(array_filter($mine['sessions'], static fn(array $s): bool => !$s['optional']))[0];
        $shift = 6 - $first['weekday'];
        $demo = $this->data($this->browser->get('programs/current'))['program'];
        $demoDays = array_column($demo['sessions'], 'weekday', 'name');
        self::assertSame(6, $demoDays[$first['name']], 'the first training day is today');
        foreach ($mineDays as $name => $day) {
            self::assertSame(($day - 1 + $shift) % 7 + 1, $demoDays[$name], "{$name}: every day moves by the same amount");
        }
        $inOrder = array_column($demo['sessions'], 'weekday');
        $sorted = $inOrder;
        sort($sorted);
        self::assertSame($sorted, $inOrder, 'positions follow the days');
        $today = array_values(array_filter($demo['weeks'][0]['days'], static fn(array $d): bool => $d['date'] === '2027-01-09'));
        self::assertCount(1, $today);

        // Not on a training day: Monday is one, so a demo made then keeps the days.
        $this->clock->advance('+2 days');
        $this->browser->post('qa/demo', ['stage' => 'week1']);
        self::assertSame($mineDays, array_column($this->data($this->browser->get('programs/current'))['program']['sessions'], 'weekday', 'name'));
    }

    public function testThePreviewNeedsAStageAndAProgram(): void
    {
        $this->makeApp(['env' => 'dev']);
        $this->planned();
        $wrong = $this->browser->post('qa/demo', ['stage' => 'week9']);
        self::assertSame([400, 'Choose week 1, week 2 or four weeks done.'], [$wrong->status, $this->data($wrong)['error']]);

        $this->makeUser('alex@example.com', 'another good passphrase', 'Alex');
        $alex = $this->browser();
        $alex->signIn('alex@example.com', 'another good passphrase');
        $none = $alex->post('qa/demo', ['stage' => 'week1']);
        self::assertSame([400, 'Make a program first: the preview copies it.'], [$none->status, $this->data($none)['error']]);

        $signedOut = $this->browser();
        $signedOut->get('session');
        self::assertSame(401, $signedOut->post('qa/demo', ['stage' => 'week1'])->status);
    }

    public function testDemoEmails(): void
    {
        self::assertSame('sam+demo@example.com', Demo::emailFor('sam@example.com'));
        self::assertSame('sam+demo@example.com', Demo::emailFor('sam+demo@example.com'));
        self::assertTrue(Demo::isDemo('sam+demo@example.com'));
        self::assertFalse(Demo::isDemo('sam@example.com'));
        self::assertFalse(Demo::isDemo('sam@demo.example.com'));
        self::assertSame('sam@example.com', Demo::ownerEmail('sam+demo@example.com'));
        self::assertSame('sam@example.com', Demo::ownerEmail('sam@example.com'));
    }

    /**
     * Sam, signed in, with the fixture program starting next Monday.
     *
     * @return array<string, mixed>
     */
    private function planned(): array
    {
        $this->makeUser();
        $this->browser = $this->browser();
        $this->browser->signIn('sam@example.com', 'correct horse battery');
        $this->browser->put('quiz', ['answers' => F::answers()]);
        $this->browser->put('profile', ['answers' => ['sex' => 'female', 'weight' => 70.5]]);
        $this->claude->queue(FakeClaude::json(F::program()));
        $id = $this->data($this->browser->post('programs'))['program']['id'];
        $program = $this->data($this->browser->post("programs/{$id}/start", ['week' => 'next']))['program'];
        self::assertSame('2027-01-11', $program['start_date']);
        return $program;
    }

    /**
     * The id of the first slot for $slug.
     *
     * @param array<string, mixed> $program
     */
    private static function slot(array $program, string $slug): int
    {
        foreach ($program['sessions'] as $session) {
            foreach ($session['slots'] as $slot) {
                if ($slot['exercise']['slug'] === $slug) {
                    return $slot['id'];
                }
            }
        }
        self::fail("No {$slug} in the program.");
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
