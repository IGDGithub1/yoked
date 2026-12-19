<?php

declare(strict_types=1);

namespace Yoked\Profile;

use Yoked\Quiz\Question;
use Yoked\Quiz\QuestionType;

/**
 * The profile's questions (docs/specs/profile.md), asked once when someone joins and changed
 * later from the You tab. Built from the quiz's parts, so the app draws them the same way.
 *
 * Heights and weights are stored in metric and shown in the account's units; the app converts.
 * Change VERSION when a change would make saved answers mean something different.
 */
final class ProfileQuestions
{
    public const int VERSION = 1;

    public const int AVOID_LENGTH = 200;

    /** Heights and weights the questions take, in metric. */
    public const float MIN_CM = 120.0;
    public const float MAX_CM = 230.0;
    public const float MIN_KG = 30.0;
    public const float MAX_KG = 300.0;

    /** Own numbers: what each may be. */
    public const array OWN_LIMITS = [
        'calories' => [1000, 6000],
        'protein'  => [20, 500],
        'carbs'    => [0, 1000],
        'fat'      => [10, 400],
    ];

    /** A target weight this close to the weight now means keeping it. */
    public const float KEEP_KG = 1.0;

    private const string LATER = 'Kept for meal ideas, which come later.';

    /**
     * Every question, in the order asked. The year of birth's range depends on this year.
     *
     * @return list<Question>
     */
    public static function all(int $thisYear): array
    {
        $rates = [];
        foreach (Pace::cases() as $pace) {
            $rates[$pace->value] = ['lose' => $pace->percentAWeek(true), 'gain' => $pace->percentAWeek(false)];
        }

        return [
            new Question(
                'units',
                QuestionType::Single,
                'Pounds and inches, or kilograms and centimetres?',
                'How weights and heights are shown. You can change it later.',
                true,
                [
                    ['value' => 'lb', 'label' => 'Pounds, feet and inches'],
                    ['value' => 'kg', 'label' => 'Kilograms and centimetres'],
                ],
            ),
            new Question(
                'sex',
                QuestionType::Single,
                'For the calorie formula: male or female?',
                'Only used to estimate the calories you burn, since the formula differs by sex.',
                true,
                Question::optionsFrom(Sex::cases()),
            ),
            new Question(
                'birth_year',
                QuestionType::Year,
                'What year were you born?',
                'You burn a little less at rest as you get older.',
                true,
                extra: ['min' => $thisYear - 100, 'max' => $thisYear - 13],
            ),
            new Question(
                'height',
                QuestionType::Height,
                'How tall are you?',
                'With your weight, it sets the calories you burn at rest.',
                true,
                extra: ['min' => self::MIN_CM, 'max' => self::MAX_CM],
            ),
            new Question(
                'weight',
                QuestionType::Weight,
                'What do you weigh now?',
                'Your starting point. You can update it any time.',
                true,
                extra: ['min' => self::MIN_KG, 'max' => self::MAX_KG],
            ),
            new Question(
                'target_weight',
                QuestionType::Weight,
                'Is there a weight you are aiming for?',
                'Sets whether your calories are a little under or over what you burn.',
                true,
                extra: [
                    'min'        => self::MIN_KG,
                    'max'        => self::MAX_KG,
                    'none_label' => 'No, about where I am now',
                ],
            ),
            new Question(
                'pace',
                QuestionType::Single,
                'How fast?',
                'Slower is easier to keep up, and when gaining, more of it is muscle.',
                true,
                Question::optionsFrom(Pace::cases()),
                // Percent of body weight a week, so the app can say what each means for them.
                extra: ['rates' => $rates],
            ),
            new Question(
                'movement',
                QuestionType::Single,
                'Outside the gym, how much do you move?',
                'Your training days are counted separately, from your training answers.',
                true,
                Question::optionsFrom(Movement::cases()),
            ),
            new Question(
                'macros',
                QuestionType::Macros,
                'How should your macros be set?',
                'How your calories are split between protein, carbs and fat. You can change it any time.',
                true,
                Question::optionsFrom(MacroStyle::cases()),
                extra: ['limits' => self::OWN_LIMITS],
            ),
            new Question(
                'diet',
                QuestionType::Single,
                'How do you eat?',
                self::LATER,
                false,
                Question::optionsFrom(Diet::cases()),
            ),
            new Question(
                'diet_needs',
                QuestionType::Multi,
                'Any of these?',
                self::LATER . ' Skip this if none apply.',
                false,
                Question::optionsFrom(DietNeed::cases()),
            ),
            new Question(
                'allergies',
                QuestionType::Multi,
                'Any food allergies?',
                self::LATER . ' Skip this if you have none.',
                false,
                Question::optionsFrom(Allergen::cases()),
            ),
            new Question(
                'avoid',
                QuestionType::Text,
                'Anything else you do not eat?',
                'Foods you avoid or dislike. ' . self::LATER,
                false,
                maxLength: self::AVOID_LENGTH,
            ),
        ];
    }

    public static function find(string $id, int $thisYear): ?Question
    {
        foreach (self::all($thisYear) as $question) {
            if ($question->id === $id) {
                return $question;
            }
        }
        return null;
    }
}
