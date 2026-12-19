<?php

declare(strict_types=1);

namespace Yoked\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Yoked\Exercises\Equipment;
use Yoked\Http\Response;
use Yoked\Quiz\Location;
use Yoked\Quiz\Questions;
use Yoked\Tests\Support\TestCase;
use Yoked\Tests\Support\TestClient;

final class QuizTest extends TestCase
{
    /** A full set of answers, as the app would send them. */
    private const array COMPLETE = [
        'goal'                => 'muscle',
        'experience'          => 'intermediate',
        'days_per_week'       => 4,
        'preferred_days'      => ['days' => ['mon', 'tue', 'thu', 'fri'], 'rule' => 'only'],
        'session_minutes'     => 60,
        'location'            => 'commercial_gym',
        'equipment'           => ['barbell', 'plate', 'dumbbell', 'rack', 'bench', 'cable_tower'],
        'limitations'         => ['areas' => ['knees'], 'note' => 'Old ACL repair on the left.'],
        'excluded_exercises'  => ['pull-up'],
        'favourite_exercises' => ['back-squat', 'romanian-deadlift'],
        'focus'               => ['back', 'arms'],
        'cardio'              => 'finisher',
        'units'               => 'kg',
        'notes'               => 'I play five-a-side on Wednesdays.',
    ];

    public function testTheQuizNeedsASignedInUser(): void
    {
        $b = $this->browser();
        $b->get('session');

        self::assertSame(401, $b->get('quiz')->status);
        self::assertSame(401, $b->put('quiz', ['answers' => ['goal' => 'muscle']])->status);
    }

    public function testANewUserGetsEveryQuestionAndNoAnswersButTheirUnits(): void
    {
        $data = self::data($this->signedIn()->get('quiz'));

        self::assertSame(Questions::VERSION, $data['version']);
        self::assertIsArray($data['questions']);
        self::assertCount(14, $data['questions']);
        self::assertSame(
            ['goal', 'experience', 'days_per_week', 'preferred_days', 'session_minutes', 'location', 'equipment',
             'limitations', 'excluded_exercises', 'favourite_exercises', 'focus', 'cardio', 'units', 'notes'],
            array_column($data['questions'], 'id'),
        );
        foreach ($data['questions'] as $question) {
            self::assertIsArray($question);
            self::assertNotSame('', $question['title']);
            self::assertNotSame('', $question['help'], "{$question['id']} says what it changes");
        }

        // The weight unit lives on the account, so it always has a value.
        self::assertSame(['units' => 'lb'], $data['answers']);
        self::assertSame(['goal', 'experience', 'days_per_week', 'session_minutes', 'location', 'equipment', 'cardio'], $data['missing']);
        self::assertFalse($data['complete']);
    }

    public function testThePickersOfferTheProgrammableExercisesWithTheirOtherNames(): void
    {
        $data = self::data($this->signedIn()->get('quiz'));

        self::assertIsArray($data['exercises']);
        self::assertCount((int) $this->db->value('SELECT COUNT(*) FROM exercises WHERE programmable = 1'), $data['exercises']);
        $bySlug = array_column($data['exercises'], null, 'slug');
        self::assertSame(
            ['slug' => 'back-squat', 'name' => 'Back Squat', 'aliases' => ['Barbell Squat', 'Squat'], 'equipment' => ['barbell', 'rack']],
            $bySlug['back-squat'],
        );
        self::assertSame([], $bySlug['plank']['aliases']);
        self::assertSame([], $bySlug['plank']['equipment']);
    }

    public function testAnswersSaveAsTheyAreGivenAndCompleteTheQuiz(): void
    {
        $b = $this->signedIn();

        $first = self::data($b->put('quiz', ['answers' => ['goal' => 'strength', 'experience' => 'beginner']]));
        self::assertSame(['goal' => 'strength', 'experience' => 'beginner', 'units' => 'lb'], $first['answers']);
        self::assertFalse($first['complete']);

        $all = self::data($b->put('quiz', ['answers' => self::COMPLETE]));
        self::assertSame(self::COMPLETE, $all['answers']);
        self::assertSame([], $all['missing']);
        self::assertTrue($all['complete']);

        // Read back in question order, whatever order they were sent in.
        $again = self::data($b->get('quiz'));
        self::assertSame(self::COMPLETE, $again['answers']);
        self::assertTrue($again['complete']);
    }

    public function testTheWeightUnitIsSavedToTheAccount(): void
    {
        $b = $this->signedIn();

        $b->put('quiz', ['answers' => ['units' => 'kg']]);

        $session = self::data($b->get('session'));
        self::assertIsArray($session['user']);
        self::assertSame('metric', $session['user']['units']);
        self::assertSame('{}', $this->db->value('SELECT answers FROM quiz_answers'));
    }

    public function testNullClearsAnAnswer(): void
    {
        $b = $this->signedIn();
        $b->put('quiz', ['answers' => ['goal' => 'muscle', 'focus' => ['chest']]]);

        $data = self::data($b->put('quiz', ['answers' => ['focus' => null]]));

        self::assertSame(['goal' => 'muscle', 'units' => 'lb'], $data['answers']);
    }

    public function testOneBadAnswerSavesNothingAndSaysWhatToFix(): void
    {
        $b = $this->signedIn();

        $r = $b->put('quiz', ['answers' => ['goal' => 'muscle', 'days_per_week' => 9, 'units' => 'stone']]);

        self::assertSame(400, $r->status);
        $data = self::data($r);
        self::assertSame('Check the highlighted answers and try again.', $data['error']);
        self::assertSame(['days_per_week' => 'Choose one of the options.', 'units' => 'Choose one of the options.'], $data['fields']);
        self::assertSame(['units' => 'lb'], self::data($b->get('quiz'))['answers']);
    }

    /** @return iterable<string, array{string, mixed, string}> */
    public static function badAnswers(): iterable
    {
        yield 'unknown goal' => ['goal', 'bulk', 'Choose one of the options.'];
        yield 'goal as a list' => ['goal', ['muscle'], 'Choose one of the options.'];
        yield 'days as text' => ['days_per_week', '4', 'Choose one of the options.'];
        yield 'days out of range' => ['days_per_week', 7, 'Choose one of the options.'];
        yield 'odd session length' => ['session_minutes', 50, 'Choose one of the options.'];
        yield 'unknown weekday' => ['preferred_days', ['monday'], 'Choose from the options shown.'];
        yield 'weekdays as text' => ['preferred_days', 'mon', 'Choose from the options shown.'];
        yield 'equipment off the checklist' => ['equipment', ['pool'], 'Choose from the options shown.'];
        yield 'three focus areas' => ['focus', ['chest', 'back', 'arms'], 'Choose up to 2.'];
        yield 'limitation off the list' => ['limitations', ['areas' => ['ankles'], 'note' => ''], 'Choose from the options shown.'];
        yield 'limitations as a list' => ['limitations', ['knees'], 'Choose from the options shown.'];
        yield 'limitations with an extra key' => ['limitations', ['areas' => [], 'side' => 'left'], 'Choose from the options shown.'];
        yield 'long limitation note' => ['limitations', ['areas' => [], 'note' => str_repeat('a', 501)], 'Shorten this to 500 characters or fewer.'];
        yield 'unknown exercise' => ['excluded_exercises', ['back-squat', 'moon-walk'], 'Some of these exercises are not on the list. Pick them again.'];
        yield 'notes as a number' => ['notes', 42, 'Type your answer as text.'];
        yield 'long notes' => ['notes', str_repeat('é', 1001), 'Shorten this to 1,000 characters or fewer.'];
    }

    #[DataProvider('badAnswers')]
    public function testEachKindOfBadAnswerIsRefused(string $id, mixed $value, string $message): void
    {
        $r = $this->signedIn()->put('quiz', ['answers' => [$id => $value]]);

        self::assertSame(400, $r->status, $r->body);
        self::assertSame([$id => $message], self::data($r)['fields']);
    }

    public function testAnExerciseOffTheProgrammableListIsRefused(): void
    {
        $slug = (string) $this->db->value('SELECT slug FROM exercises WHERE programmable = 0 ORDER BY slug LIMIT 1');

        $r = $this->signedIn()->put('quiz', ['answers' => ['favourite_exercises' => [$slug]]]);

        self::assertSame(['favourite_exercises' => 'Some of these exercises are not on the list. Pick them again.'], self::data($r)['fields']);
    }

    public function testTooManyExercisesIsRefused(): void
    {
        $slugs = array_map('strval', array_column(
            $this->db->all('SELECT slug FROM exercises WHERE programmable = 1 ORDER BY slug LIMIT 11'),
            'slug',
        ));

        $r = $this->signedIn()->put('quiz', ['answers' => ['favourite_exercises' => $slugs]]);

        self::assertSame(['favourite_exercises' => 'Pick up to 10 exercises.'], self::data($r)['fields']);
    }

    public function testAnUnknownQuestionIsRefused(): void
    {
        $r = $this->signedIn()->put('quiz', ['answers' => ['star_sign' => 'leo']]);

        self::assertSame(400, $r->status);
        self::assertSame(['star_sign' => 'There is no such question. Reload the app and try again.'], self::data($r)['fields']);
    }

    public function testAnswersMustComeAsAnObject(): void
    {
        $b = $this->signedIn();

        self::assertSame(400, $b->put('quiz', ['answers' => ['muscle']])->status);
        self::assertSame(400, $b->put('quiz', ['answers' => 'muscle'])->status);
        self::assertSame(400, $b->put('quiz', [])->status);
        self::assertSame(200, $b->put('quiz', ['answers' => []])->status);
    }

    public function testListsAreTidied(): void
    {
        $data = self::data($this->signedIn()->put('quiz', ['answers' => [
            'preferred_days'     => ['fri', 'mon', 'fri'],
            'equipment'          => ['dumbbell', 'barbell', 'dumbbell'],
            'focus'              => ['legs', 'chest', 'legs'],
            'excluded_exercises' => ['pull-up', 'back-squat', 'pull-up'],
        ]]));

        $answers = $data['answers'];
        self::assertIsArray($answers);
        // A plain list of days, as the first version of the quiz saved them, means only those days.
        self::assertSame(['days' => ['mon', 'fri'], 'rule' => 'only'], $answers['preferred_days'], 'in week order');
        self::assertSame(['barbell', 'dumbbell'], $answers['equipment'], 'in checklist order');
        self::assertSame(['chest', 'legs'], $answers['focus'], 'in option order');
        self::assertSame(['pull-up', 'back-squat'], $answers['excluded_exercises'], 'in the order picked');
    }

    public function testFreeTextIsTidiedAndEmptyTextClearsTheAnswer(): void
    {
        $b = $this->signedIn();

        $data = self::data($b->put('quiz', ['answers' => [
            'notes'       => "  Night shifts.\r\nTrain after 6pm.\x07  ",
            'limitations' => ['areas' => ['wrists', 'knees']],
        ]]));
        $answers = $data['answers'];
        self::assertIsArray($answers);
        self::assertSame("Night shifts.\nTrain after 6pm.", $answers['notes']);
        self::assertSame(['areas' => ['knees', 'wrists'], 'note' => ''], $answers['limitations']);

        $cleared = self::data($b->put('quiz', ['answers' => ['notes' => '   ']]));
        self::assertIsArray($cleared['answers']);
        self::assertArrayNotHasKey('notes', $cleared['answers']);
    }

    public function testAnExerciseCannotBeBothLovedAndRefused(): void
    {
        $b = $this->signedIn();
        $b->put('quiz', ['answers' => ['excluded_exercises' => ['back-squat']]]);

        $r = $b->put('quiz', ['answers' => ['favourite_exercises' => ['pull-up', 'back-squat']]]);

        self::assertSame(400, $r->status);
        self::assertSame(
            ['favourite_exercises' => 'Back Squat is on both lists: exercises you love and exercises you will not do. Take it off one of them.'],
            self::data($r)['fields'],
        );

        // Moving it from one list to the other in one save is fine.
        $moved = $b->put('quiz', ['answers' => ['excluded_exercises' => [], 'favourite_exercises' => ['back-squat']]]);
        self::assertSame(200, $moved->status, $moved->body);
    }

    public function testTheDaysPickedMustCoverTheDaysTrained(): void
    {
        $b = $this->signedIn();
        $b->put('quiz', ['answers' => ['days_per_week' => 4]]);

        $message = 'Pick at least 4 days, since you train 4 days a week. Or choose “Any day, these first”, or pick none if any day works.';
        $r = $b->put('quiz', ['answers' => ['preferred_days' => ['mon', 'tue', 'wed']]]);
        self::assertSame(400, $r->status);
        self::assertSame(['preferred_days' => $message], self::data($r)['fields']);
        $mostly = $b->put('quiz', ['answers' => ['preferred_days' => ['days' => ['mon', 'tue', 'wed'], 'rule' => 'mostly']]]);
        self::assertSame(['preferred_days' => $message], self::data($mostly)['fields'], 'mostly keeps training on the days picked');
        // With any day allowed, three picked days come first and the fourth goes elsewhere.
        $any = $b->put('quiz', ['answers' => ['preferred_days' => ['days' => ['mon', 'tue', 'wed'], 'rule' => 'any']]]);
        self::assertSame(200, $any->status, $any->body);
        self::assertSame(200, $b->put('quiz', ['answers' => ['preferred_days' => ['days' => ['mon', 'tue', 'wed', 'fri'], 'rule' => 'only']]])->status);

        // Training more days later is saved, and the days question is asked again.
        $more = $b->put('quiz', ['answers' => ['days_per_week' => 5]]);
        self::assertSame(200, $more->status, $more->body);
        self::assertContains('preferred_days', self::data($more)['missing']);
        // Picking none means any day works.
        $none = $b->put('quiz', ['answers' => ['preferred_days' => null]]);
        self::assertNotContains('preferred_days', self::data($none)['missing']);
    }

    public function testEasyCardioSessionsNeedAFreeDay(): void
    {
        $b = $this->signedIn();
        $b->put('quiz', ['answers' => self::COMPLETE]);

        // Four days picked, four trained: no day left for them.
        $r = $b->put('quiz', ['answers' => ['cardio' => 'sessions']]);
        self::assertSame(400, $r->status);
        self::assertSame(
            ['cardio' => 'Easy sessions need a free day, and you train on every day you picked. Choose another option, or go back and pick another day.'],
            self::data($r)['fields'],
        );

        $fifth = $b->put('quiz', ['answers' => ['preferred_days' => ['mon', 'tue', 'wed', 'thu', 'fri'], 'cardio' => 'sessions']]);
        self::assertSame(200, $fifth->status, $fifth->body);
        self::assertTrue(self::data($fifth)['complete']);

        // Taking the free day away again sends the person back to the cardio question.
        $fewer = $b->put('quiz', ['answers' => ['preferred_days' => ['mon', 'tue', 'thu', 'fri']]]);
        self::assertSame(200, $fewer->status, $fewer->body);
        self::assertSame(['cardio'], self::data($fewer)['missing']);
        self::assertFalse(self::data($fewer)['complete']);

        // Unless they may go on another day.
        $mostly = $b->put('quiz', ['answers' => ['preferred_days' => ['days' => ['mon', 'tue', 'thu', 'fri'], 'rule' => 'mostly']]]);
        self::assertSame(200, $mostly->status, $mostly->body);
        self::assertTrue(self::data($mostly)['complete']);
    }

    public function testTheDaysAnswerSaysHowStrictlyToKeepToThem(): void
    {
        $b = $this->signedIn();
        $question = null;
        foreach (self::data($b->get('quiz'))['questions'] as $q) {
            if ($q['id'] === 'preferred_days') {
                $question = $q;
            }
        }
        self::assertIsArray($question);
        self::assertSame(['only', 'mostly', 'any'], array_column($question['rules'], 'value'));
        self::assertSame('only', $question['default_rule']);
        foreach ($question['rules'] as $rule) {
            self::assertNotSame('', $rule['hint'], "{$rule['value']} says what it means");
        }

        $saved = self::data($b->put('quiz', ['answers' => ['preferred_days' => ['days' => ['sat', 'mon'], 'rule' => 'any']]]));
        self::assertSame(['days' => ['mon', 'sat'], 'rule' => 'any'], $saved['answers']['preferred_days']);
        $noRule = self::data($b->put('quiz', ['answers' => ['preferred_days' => ['days' => ['tue']]]]));
        self::assertSame(['days' => ['tue'], 'rule' => 'only'], $noRule['answers']['preferred_days']);

        $badRule = $b->put('quiz', ['answers' => ['preferred_days' => ['days' => ['mon'], 'rule' => 'sometimes']]]);
        self::assertSame(['preferred_days' => 'Choose how strictly to keep to these days.'], self::data($badRule)['fields']);
        $extra = $b->put('quiz', ['answers' => ['preferred_days' => ['days' => ['mon'], 'rule' => 'only', 'also' => 1]]]);
        self::assertSame(['preferred_days' => 'Choose from the options shown.'], self::data($extra)['fields']);
    }

    public function testGoalsSayWhatTheyMean(): void
    {
        $goal = self::data($this->signedIn()->get('quiz'))['questions'][0];
        self::assertSame('goal', $goal['id']);
        self::assertSame(
            ['Build muscle', 'Tone up', 'Get stronger', 'Lose weight', 'Improve my cardio', 'All-round fitness'],
            array_column($goal['options'], 'label'),
        );
        self::assertSame('Leaner and firmer, without bulking up.', $goal['options'][1]['hint']);
        self::assertSame(['muscle', 'tone', 'strength', 'fat_loss', 'endurance', 'general'], array_column($goal['options'], 'value'));
    }

    public function testSavedAnswersThatNoLongerFitAreDroppedWhenRead(): void
    {
        $b = $this->signedIn();
        $userId = (int) $this->db->value('SELECT id FROM users');
        $this->db->run(
            'INSERT INTO quiz_answers (user_id, version, answers) VALUES (?, 1, ?)',
            [$userId, json_encode([
                'goal'                => 'muscle',
                'days_per_week'       => 8,
                'focus'               => 'chest',
                'excluded_exercises'  => ['back-squat', 'an-exercise-since-removed'],
                'favourite_exercises' => ['back-squat'],
                'retired_question'    => 'yes',
            ])],
        );

        $data = self::data($b->get('quiz'));

        self::assertSame(['goal' => 'muscle', 'excluded_exercises' => ['back-squat'], 'units' => 'lb'], $data['answers']);
        self::assertContains('days_per_week', $data['missing']);

        // The next save writes back only what still fits.
        $b->put('quiz', ['answers' => ['experience' => 'advanced']]);
        $stored = json_decode((string) $this->db->value('SELECT answers FROM quiz_answers'), true);
        self::assertSame(['goal' => 'muscle', 'experience' => 'advanced', 'excluded_exercises' => ['back-squat']], $stored);
    }

    public function testEachUserHasTheirOwnAnswers(): void
    {
        $sam = $this->signedIn();
        $sam->put('quiz', ['answers' => ['goal' => 'muscle']]);

        $this->makeUser('alex@example.com', 'another long password', 'Alex');
        $alex = $this->browser();
        $alex->signIn('alex@example.com', 'another long password');

        self::assertSame(['units' => 'lb'], self::data($alex->get('quiz'))['answers']);
        self::assertSame(['goal' => 'muscle', 'units' => 'lb'], self::data($sam->get('quiz'))['answers']);
    }

    public function testTheEquipmentChecklistCoversEveryProgrammableExercise(): void
    {
        $offered = array_map(static fn(Equipment $e): string => $e->value, Questions::equipmentChoices());
        self::assertSame($offered, array_unique($offered), 'no item twice');

        $needed = [];
        foreach ($this->db->all('SELECT equipment FROM exercises WHERE programmable = 1') as $row) {
            $list = json_decode((string) $row['equipment'], true);
            self::assertIsArray($list);
            foreach ($list as $item) {
                $needed[(string) $item] = true;
            }
        }
        $missing = array_diff(array_keys($needed), $offered);
        self::assertSame([], array_values($missing), 'equipment a programmable exercise needs but the quiz never offers');

        foreach (Location::cases() as $location) {
            foreach ($location->equipment() as $equipment) {
                self::assertContains($equipment->value, $offered, "{$location->value} starts with something on the checklist");
            }
        }
    }

    public function testTheEquipmentQuestionCarriesItsGroupsAndStartingLists(): void
    {
        $questions = self::data($this->signedIn()->get('quiz'))['questions'];
        self::assertIsArray($questions);
        $equipment = array_column($questions, null, 'id')['equipment'];

        self::assertSame('equipment', $equipment['type']);
        self::assertSame(['Free weights', 'Racks and benches', 'Machines', 'Small equipment', 'Cardio machines'], array_column($equipment['groups'], 'label'));
        self::assertSame(['resistance_band', 'pull_up_bar'], $equipment['defaults']['minimal']);
        self::assertSame(array_column($equipment['options'], 'value'), $equipment['defaults']['commercial_gym']);
    }

    public function testTheTimeZoneIsSavedToTheAccount(): void
    {
        $b = $this->signedIn();

        $r = $b->put('account', ['timezone' => 'America/Chicago']);

        self::assertSame(200, $r->status, $r->body);
        $user = self::data($r)['user'];
        self::assertIsArray($user);
        self::assertSame('America/Chicago', $user['timezone']);

        self::assertSame(200, $b->put('account', ['timezone' => 'UTC'])->status);
        self::assertSame(200, $b->put('account', ['timezone' => 'America/Argentina/Buenos_Aires'])->status);
    }

    public function testAnUnknownTimeZoneIsRefused(): void
    {
        $b = $this->signedIn();

        $r = $b->put('account', ['timezone' => 'Mars/Olympus_Mons']);

        self::assertSame(400, $r->status);
        self::assertSame('That time zone is not recognised. Check the time zone setting on your device.', self::data($r)['error']);
        // Offsets and abbreviations have no daylight saving rules.
        self::assertSame(400, $b->put('account', ['timezone' => '+05:30'])->status);
        self::assertSame(400, $b->put('account', ['timezone' => 'EST'])->status);
        self::assertSame(400, $b->put('account', [])->status);
        self::assertSame('UTC', $this->db->value('SELECT timezone FROM users'));
    }

    public function testTheAccountNeedsASignedInUser(): void
    {
        $b = $this->browser();
        $b->get('session');

        self::assertSame(401, $b->put('account', ['timezone' => 'Europe/London'])->status);
    }

    private function signedIn(): TestClient
    {
        $this->makeUser();
        $b = $this->browser();
        $b->signIn('sam@example.com', 'correct horse battery');
        return $b;
    }

    /** @return array<string, mixed> */
    private static function data(Response $r): array
    {
        $data = $r->data();
        self::assertIsArray($data, $r->body);
        /** @var array<string, mixed> $data */
        return $data;
    }
}
