<?php

declare(strict_types=1);

namespace Yoked\Tests;

use Yoked\Http\Response;
use Yoked\Profile\ProfileQuestions;
use Yoked\Tests\Support\TestCase;
use Yoked\Tests\Support\TestClient;

/**
 * The profile endpoints (src/Routes/ProfileRoutes.php). The clock says 2027-01-04.
 */
final class ProfileTest extends TestCase
{
    /** The answers the targets need, as the app sends them: metric, whatever the units. */
    private const array COMPLETE = [
        'units'         => 'kg',
        'sex'           => 'male',
        'birth_year'    => 1987,
        'height'        => 180,
        'weight'        => 90,
        'target_weight' => 80,
        'pace'          => 'steadily',
        'movement'      => 'some',
        'macros'        => ['style' => 'balanced'],
    ];

    public function testTheProfileNeedsASignedInUser(): void
    {
        $b = $this->browser();
        $b->get('session');

        self::assertSame(401, $b->get('profile')->status);
        self::assertSame(401, $b->put('profile', ['answers' => ['sex' => 'male']])->status);
    }

    public function testANewUserGetsEveryQuestionAndOnlyTheirUnits(): void
    {
        $data = self::data($this->signedIn()->get('profile'));

        self::assertSame(ProfileQuestions::VERSION, $data['version']);
        self::assertIsArray($data['questions']);
        self::assertSame(
            ['units', 'sex', 'birth_year', 'height', 'weight', 'target_weight', 'pace', 'movement', 'macros',
             'diet', 'diet_needs', 'allergies', 'avoid'],
            array_column($data['questions'], 'id'),
        );
        foreach ($data['questions'] as $question) {
            self::assertIsArray($question);
            self::assertNotSame('', $question['title']);
            self::assertNotSame('', $question['help'], "{$question['id']} says why it is asked");
        }
        $byId = array_column($data['questions'], null, 'id');
        self::assertSame([1927, 2014], [$byId['birth_year']['min'], $byId['birth_year']['max']]);
        self::assertSame('No, about where I am now', $byId['target_weight']['none_label']);
        self::assertSame(['lose' => 0.5, 'gain' => 0.3], $byId['pace']['rates']['steadily']);
        self::assertSame(['calories' => [1000, 6000], 'protein' => [20, 500], 'carbs' => [0, 1000], 'fat' => [10, 400]], $byId['macros']['limits']);
        self::assertSame(['balanced', 'protein', 'low_carb', 'own'], array_column($byId['macros']['options'], 'value'));
        self::assertFalse($byId['diet']['required']);

        // The units live on the account, so they always have an answer.
        self::assertSame(['units' => 'lb'], $data['answers']);
        self::assertSame(['sex', 'birth_year', 'height', 'weight', 'target_weight', 'movement', 'macros'], $data['missing']);
        self::assertSame(['pace'], $data['skipped'], 'no weight yet, so nothing to move towards');
        self::assertFalse($data['complete']);
        self::assertNull($data['targets']);
    }

    public function testAnswersSaveAsTheyAreGivenAndCompleteTheProfile(): void
    {
        $b = $this->signedIn();

        $first = self::data($b->put('profile', ['answers' => ['sex' => 'male', 'birth_year' => 1987]]));
        self::assertSame(['units' => 'lb', 'sex' => 'male', 'birth_year' => 1987], $first['answers']);
        self::assertFalse($first['complete']);
        self::assertNull($first['targets']);

        $data = self::data($b->put('profile', ['answers' => self::COMPLETE]));
        self::assertSame([
            'units'         => 'kg',
            'sex'           => 'male',
            'birth_year'    => 1987,
            // Whole numbers arrive as JSON integers.
            'height'        => 180,
            'weight'        => 90,
            'target_weight' => 80,
            'pace'          => 'steadily',
            'movement'      => 'some',
            'macros'        => ['style' => 'balanced'],
        ], $data['answers']);
        self::assertSame([], $data['missing']);
        self::assertSame([], $data['skipped']);
        self::assertTrue($data['complete']);

        // No training answers yet, so no training days: 1,830 × 1.3 = 2,379, less 495 to lose
        // half a percent a week.
        self::assertIsArray($data['targets']);
        self::assertSame(['calories' => 1880, 'daily' => 2379, 'kg_per_week' => -0.45], array_intersect_key(
            $data['targets'],
            ['calories' => 0, 'daily' => 0, 'kg_per_week' => 0],
        ));

        self::assertSame($data, self::data($b->get('profile')), 'read back as saved');
        self::assertSame('metric', $this->db->value("SELECT units FROM users WHERE email = 'sam@example.com'"));
    }

    public function testTrainingDaysComeFromTheTrainingAnswers(): void
    {
        $b = $this->signedIn();
        self::assertSame(200, $b->put('quiz', ['answers' => ['days_per_week' => 4]])->status);

        $targets = self::data($b->put('profile', ['answers' => self::COMPLETE]))['targets'];
        self::assertIsArray($targets);
        self::assertSame(2745, $targets['daily'], '1,830 × (1.3 + 4 × 0.05)');
        self::assertSame(2250, $targets['calories']);
        self::assertSame(175, $targets['protein']);
        self::assertSame(75, $targets['fat']);
        self::assertSame(220, $targets['carbs']);
    }

    public function testNoTargetWeightSkipsThePace(): void
    {
        $b = $this->signedIn();
        $data = self::data($b->put('profile', ['answers' => ['target_weight' => 'none', 'pace' => null] + self::COMPLETE]));

        self::assertSame('none', $data['answers']['target_weight']);
        self::assertArrayNotHasKey('pace', $data['answers']);
        self::assertSame(['pace'], $data['skipped']);
        self::assertTrue($data['complete']);

        // A target within a kilogram is keeping too, and a pace saved before is kept but unused.
        $data = self::data($b->put('profile', ['answers' => ['target_weight' => 90.6, 'pace' => 'gently']]));
        self::assertSame(['pace'], $data['skipped']);
        self::assertSame('gently', $data['answers']['pace']);
        self::assertTrue($data['complete']);

        // A real target asks for the pace again, if it is missing.
        $data = self::data($b->put('profile', ['answers' => ['target_weight' => 85, 'pace' => null]]));
        self::assertSame(['pace'], $data['missing']);
        self::assertFalse($data['complete']);
        self::assertNull($data['targets']);
    }

    public function testTheWeightNowIsTodaysBodyWeight(): void
    {
        $userId = $this->makeUser();
        $this->app->users->setTimezone($userId, 'Pacific/Auckland');
        $b = $this->browser();
        $b->signIn('sam@example.com', 'correct horse battery');

        $b->put('profile', ['answers' => ['weight' => 90.456]]);
        // Noon in London is one in the morning the next day in Auckland.
        self::assertSame(
            [['on_date' => '2027-01-05', 'kg' => '90.46']],
            $this->db->all('SELECT on_date, kg FROM body_weights WHERE user_id = ?', [$userId]),
        );
        self::assertNull($this->db->value('SELECT JSON_EXTRACT(answers, "$.weight") FROM profile_answers WHERE user_id = ?', [$userId]));

        // Again the same day replaces it; a later day adds one, and the latest is the answer.
        $b->put('profile', ['answers' => ['weight' => 89.9]]);
        self::assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM body_weights WHERE user_id = ?', [$userId]));
        $this->clock->advance('+2 days');
        $data = self::data($b->put('profile', ['answers' => ['weight' => 89.1]]));
        self::assertSame(89.1, $data['answers']['weight']);
        self::assertSame(
            [['on_date' => '2027-01-05', 'kg' => '89.90'], ['on_date' => '2027-01-07', 'kg' => '89.10']],
            $this->db->all('SELECT on_date, kg FROM body_weights WHERE user_id = ? ORDER BY on_date', [$userId]),
        );
    }

    public function testAWeightEnteredEarlierDoesNotReplaceALaterOne(): void
    {
        $userId = $this->makeUser();
        $weights = $this->app->bodyWeights;

        $weights->record($userId, '2027-01-04', 90.0, '2027-01-04 08:00:00.000');
        $weights->record($userId, '2027-01-04', 91.0, '2027-01-04 07:00:00.000');
        self::assertSame(['kg' => 90.0, 'on_date' => '2027-01-04'], $weights->latest($userId), 'a phone sending late');

        $weights->record($userId, '2027-01-04', 89.5, '2027-01-04 09:00:00.000');
        self::assertSame(['kg' => 89.5, 'on_date' => '2027-01-04'], $weights->latest($userId));
    }

    public function testNullClearsAnAnswerExceptTheWeightAndUnits(): void
    {
        $b = $this->signedIn();
        $b->put('profile', ['answers' => self::COMPLETE + ['diet' => 'vegetarian']]);

        $data = self::data($b->put('profile', ['answers' => ['diet' => null, 'movement' => null]]));
        self::assertArrayNotHasKey('diet', $data['answers']);
        self::assertSame(['movement'], $data['missing']);

        $r = $b->put('profile', ['answers' => ['weight' => null, 'units' => null]]);
        self::assertSame(400, $r->status);
        self::assertSame(['weight' => 'This one needs an answer.', 'units' => 'This one needs an answer.'], self::data($r)['fields']);
    }

    public function testOneBadAnswerSavesNothingAndSaysWhatToFix(): void
    {
        $b = $this->signedIn();

        $r = $b->put('profile', ['answers' => [
            'sex'           => 'male',
            'birth_year'    => 2020,
            'height'        => 250,
            'weight'        => 'none',
            'target_weight' => 10,
            'pace'          => 'quickly',
            'movement'      => ['some'],
            'diet_needs'    => ['halal', 'paleo'],
            'avoid'         => str_repeat('x', 201),
            'mood'          => 'great',
        ]]);
        self::assertSame(400, $r->status);
        $data = self::data($r);
        self::assertSame('Check the highlighted answers and try again.', $data['error']);
        self::assertSame([
            'birth_year'    => 'Type the year you were born, between 1927 and 2014.',
            'height'        => 'Type a height between 4 ft 0 in and 7 ft 6 in.',
            'weight'        => 'Type a weight between 67 and 661 lb.',
            'target_weight' => 'Type a weight between 67 and 661 lb.',
            'pace'          => 'Choose one of the options.',
            'movement'      => 'Choose one of the options.',
            'diet_needs'    => 'Choose from the options shown.',
            'avoid'         => 'Shorten this to 200 characters or fewer.',
            'mood'          => 'There is no such question. Reload the app and try again.',
        ], $data['fields']);

        self::assertSame(['units' => 'lb'], self::data($b->get('profile'))['answers'], 'not even the good one');
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM body_weights'));
    }

    public function testMessagesUseTheUnitsBeingSaved(): void
    {
        $r = $this->signedIn()->put('profile', ['answers' => ['units' => 'kg', 'height' => 100, 'weight' => 400]]);

        self::assertSame(400, $r->status);
        self::assertSame([
            'height' => 'Type a height between 120 and 230 cm.',
            'weight' => 'Type a weight between 30 and 300 kg.',
        ], self::data($r)['fields']);
        self::assertSame('imperial', $this->db->value("SELECT units FROM users WHERE email = 'sam@example.com'"));
    }

    public function testOwnMacrosMustBeInRangeAndAddUp(): void
    {
        $b = $this->signedIn();
        $own = ['calories' => 2400, 'protein' => 180, 'carbs' => 240, 'fat' => 80];

        $data = self::data($b->put('profile', ['answers' => ['macros' => ['style' => 'own', 'own' => $own]] + self::COMPLETE]));
        self::assertSame(['style' => 'own', 'own' => $own], $data['answers']['macros']);
        self::assertIsArray($data['targets']);
        self::assertSame($own + ['style' => 'own'], array_intersect_key($data['targets'], $own + ['style' => 0]));

        $fields = static fn(Response $r): mixed => self::data($r)['fields']['macros'] ?? null;
        self::assertSame('Type your calories, protein, carbs and fat.', $fields($b->put('profile', ['answers' => ['macros' => ['style' => 'own']]])));
        self::assertSame(
            'Protein should be a whole number from 20 to 500 g.',
            $fields($b->put('profile', ['answers' => ['macros' => ['style' => 'own', 'own' => ['protein' => 180.5] + $own]]])),
        );
        self::assertSame(
            'Calories should be a whole number from 1,000 to 6,000 kcal.',
            $fields($b->put('profile', ['answers' => ['macros' => ['style' => 'own', 'own' => ['calories' => 900] + $own]]])),
        );
        self::assertSame(
            'Your protein, carbs and fat add up to 2,400 kcal, not 3,000. Change a number, or set your calories to 2,400.',
            $fields($b->put('profile', ['answers' => ['macros' => ['style' => 'own', 'own' => ['calories' => 3000] + $own]]])),
        );
        self::assertSame('Choose one of the options.', $fields($b->put('profile', ['answers' => ['macros' => ['style' => 'keto']]])));
        self::assertSame('Choose one of the options.', $fields($b->put('profile', ['answers' => ['macros' => 'balanced']])));

        // Within a tenth is close enough: labels round.
        $close = ['calories' => 2600] + $own;
        self::assertSame(200, $b->put('profile', ['answers' => ['macros' => ['style' => 'own', 'own' => $close]]])->status);

        // Another style drops the numbers.
        $data = self::data($b->put('profile', ['answers' => ['macros' => ['style' => 'protein', 'own' => $own]]]));
        self::assertSame(['style' => 'protein'], $data['answers']['macros']);
    }

    public function testListsKeepTheOptionOrderAndTextIsTidied(): void
    {
        $b = $this->signedIn();

        $data = self::data($b->put('profile', ['answers' => [
            'allergies' => ['sesame', 'peanuts', 'peanuts'],
            'avoid'     => "  Mushrooms.\r\nOlives.  ",
        ]]));
        self::assertSame(['peanuts', 'sesame'], $data['answers']['allergies']);
        self::assertSame("Mushrooms.\nOlives.", $data['answers']['avoid']);

        // Empty is the same as no answer.
        $data = self::data($b->put('profile', ['answers' => ['allergies' => [], 'avoid' => '  ']]));
        self::assertArrayNotHasKey('allergies', $data['answers']);
        self::assertArrayNotHasKey('avoid', $data['answers']);
    }

    public function testTheAnswersMustBeAnObject(): void
    {
        $b = $this->signedIn();

        foreach ([['male'], 'male', null] as $answers) {
            $r = $b->put('profile', ['answers' => $answers]);
            self::assertSame(400, $r->status);
            self::assertSame('Send the answers as an object keyed by question.', self::data($r)['error']);
        }
        self::assertSame(200, $b->put('profile', ['answers' => []])->status, 'nothing to change is fine');
    }

    public function testSavedAnswersThatNoLongerFitAreDroppedWhenRead(): void
    {
        $b = $this->signedIn();
        $b->put('profile', ['answers' => ['sex' => 'male']]);
        $this->db->run(
            "UPDATE profile_answers SET answers = JSON_SET(answers, '$.birth_year', 1900, '$.diet', 'keto', '$.retired', true)",
        );

        self::assertSame(['units' => 'lb', 'sex' => 'male'], self::data($b->get('profile'))['answers']);
    }

    public function testEachUserHasTheirOwnProfile(): void
    {
        $sam = $this->signedIn();
        $this->makeUser('alex@example.com', 'another fine password', 'Alex');
        $alex = $this->browser();
        $alex->signIn('alex@example.com', 'another fine password');

        $sam->put('profile', ['answers' => self::COMPLETE]);
        $alex->put('profile', ['answers' => ['sex' => 'female']]);

        self::assertSame(['units' => 'lb', 'sex' => 'female'], self::data($alex->get('profile'))['answers']);
        self::assertTrue(self::data($sam->get('profile'))['complete']);
    }

    public function testTheSessionSaysWhetherTheProfileIsComplete(): void
    {
        $b = $this->browser();
        self::assertNull(self::data($b->get('session'))['profile']);

        $this->makeUser();
        $b->signIn('sam@example.com', 'correct horse battery');
        self::assertSame(['complete' => false], self::data($b->get('session'))['profile']);

        $b->put('profile', ['answers' => self::COMPLETE]);
        self::assertSame(['complete' => true], self::data($b->get('session'))['profile']);
    }

    public function testTheTrainingQuizNoLongerAsksForUnits(): void
    {
        $b = $this->signedIn();
        $b->put('profile', ['answers' => ['units' => 'kg']]);

        $quiz = self::data($b->get('quiz'));
        self::assertIsArray($quiz['questions']);
        self::assertNotContains('units', array_column($quiz['questions'], 'id'));
        self::assertArrayNotHasKey('units', $quiz['answers']);
        self::assertSame('metric', $this->db->value("SELECT units FROM users WHERE email = 'sam@example.com'"));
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
