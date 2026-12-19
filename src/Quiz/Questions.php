<?php

declare(strict_types=1);

namespace Yoked\Quiz;

use Yoked\Exercises\Equipment;

/**
 * The training quiz: fourteen questions, each of which changes the program.
 *
 * The questions live here and nowhere else. The app draws its screens from them and the server
 * checks answers against them, so the two cannot disagree. Change VERSION when a change would
 * make saved answers mean something different, and convert old answers where they are read.
 *
 * Version 2: preferred_days became {days, rule}; a plain list of days, from version 1, means
 * "only these days" (TrainingDays reads both). Goals gained Tone up and Improve my cardio.
 */
final class Questions
{
    public const int VERSION = 2;

    /** Longest free-text answers, in characters. */
    public const int NOTE_LENGTH = 500;
    public const int NOTES_LENGTH = 1000;

    /** @var list<Question>|null */
    private static ?array $all = null;

    /** @return list<Question> */
    public static function all(): array
    {
        return self::$all ??= self::build();
    }

    public static function find(string $id): ?Question
    {
        foreach (self::all() as $question) {
            if ($question->id === $id) {
                return $question;
            }
        }
        return null;
    }

    /**
     * The equipment checklist, in groups. Only equipment that a programmable exercise needs is
     * offered; a test keeps this in step with the library.
     *
     * @return list<array{label: string, items: list<array{Equipment, string}>}>
     */
    public static function equipmentGroups(): array
    {
        return [
            ['label' => 'Free weights', 'items' => [
                [Equipment::Barbell, 'Barbell'],
                [Equipment::Plate, 'Weight plates'],
                [Equipment::TrapBar, 'Trap bar'],
                [Equipment::Dumbbell, 'Dumbbells'],
                [Equipment::Kettlebell, 'Kettlebells'],
            ]],
            ['label' => 'Racks and benches', 'items' => [
                [Equipment::Rack, 'Squat rack'],
                [Equipment::Bench, 'Flat bench'],
                [Equipment::InclineBench, 'Adjustable or incline bench'],
                [Equipment::PullUpBar, 'Pull-up bar'],
                [Equipment::DipStation, 'Dip station'],
                [Equipment::BackExtBench, 'Back extension bench'],
                [Equipment::Box, 'Plyo box'],
            ]],
            ['label' => 'Machines', 'items' => [
                [Equipment::CableTower, 'Cable machine'],
                [Equipment::Selectorized, 'Weight-stack machines'],
                [Equipment::PlateLoaded, 'Plate-loaded machines'],
                [Equipment::SmithMachine, 'Smith machine'],
                [Equipment::LegPress, 'Leg press'],
                [Equipment::HackSquat, 'Hack squat'],
                [Equipment::AssistedMachine, 'Assisted pull-up and dip machine'],
            ]],
            ['label' => 'Small equipment', 'items' => [
                [Equipment::ResistanceBand, 'Resistance bands'],
                [Equipment::MedicineBall, 'Medicine ball'],
                [Equipment::ExerciseBall, 'Exercise ball'],
                [Equipment::AbWheel, 'Ab wheel'],
                [Equipment::Trx, 'Suspension trainer'],
                [Equipment::JumpRope, 'Jump rope'],
                [Equipment::BattleRopes, 'Battle ropes'],
            ]],
            ['label' => 'Cardio machines', 'items' => [
                [Equipment::Treadmill, 'Treadmill'],
                [Equipment::UprightBike, 'Exercise bike'],
                [Equipment::RecumbentBike, 'Recumbent bike'],
                [Equipment::Rower, 'Rowing machine'],
                [Equipment::Elliptical, 'Elliptical'],
                [Equipment::StairMachine, 'Stair climber'],
            ]],
        ];
    }

    /** @return list<Equipment> */
    public static function equipmentChoices(): array
    {
        $choices = [];
        foreach (self::equipmentGroups() as $group) {
            foreach ($group['items'] as [$equipment]) {
                $choices[] = $equipment;
            }
        }
        return $choices;
    }

    /** @return list<Question> */
    private static function build(): array
    {
        $groups = array_map(static fn(array $g): array => [
            'label'  => $g['label'],
            'values' => array_map(static fn(array $item): string => $item[0]->value, $g['items']),
        ], self::equipmentGroups());

        $equipmentOptions = [];
        foreach (self::equipmentGroups() as $group) {
            foreach ($group['items'] as [$equipment, $label]) {
                $equipmentOptions[] = ['value' => $equipment->value, 'label' => $label];
            }
        }

        $defaults = [];
        foreach (Location::cases() as $location) {
            $defaults[$location->value] = array_map(static fn(Equipment $e): string => $e->value, $location->equipment());
        }

        return [
            new Question(
                'goal',
                QuestionType::Single,
                'What is your main goal?',
                'Sets your rep ranges and rest times, and whether some of your days are cardio days.',
                true,
                Question::optionsFrom(Goal::cases()),
            ),
            new Question(
                'experience',
                QuestionType::Single,
                'How long have you been training consistently?',
                'Sets how much you do each week and how the four weeks build.',
                true,
                Question::optionsFrom(Experience::cases()),
            ),
            new Question(
                'days_per_week',
                QuestionType::Number,
                'How many days a week can you train?',
                'Sets how many sessions you get. For some goals, some of them are cardio days.',
                true,
                array_map(static fn(int $n): array => ['value' => $n, 'label' => (string) $n], range(2, 6)),
            ),
            new Question(
                'preferred_days',
                QuestionType::Weekdays,
                'Which days can you train?',
                'Pick the days that suit you, then choose how strictly to keep to them. Skip this if any day works.',
                false,
                Question::optionsFrom(Weekday::cases()),
                extra: ['rules' => Question::optionsFrom(DayRule::cases()), 'default_rule' => DayRule::Only->value],
            ),
            new Question(
                'session_minutes',
                QuestionType::Number,
                'How long can a session be?',
                'Sets how many exercises and sets fit into each session.',
                true,
                array_map(static fn(int $n): array => ['value' => $n, 'label' => "{$n} minutes"], [30, 45, 60, 75, 90]),
            ),
            new Question(
                'location',
                QuestionType::Single,
                'Where do you train?',
                'Fills in the equipment list on the next screen.',
                true,
                Question::optionsFrom(Location::cases()),
            ),
            new Question(
                'equipment',
                QuestionType::Equipment,
                'What equipment do you have?',
                'Your program only uses exercises you can do with this. Untick anything you do not have.',
                true,
                $equipmentOptions,
                extra: ['groups' => $groups, 'defaults' => $defaults],
            ),
            new Question(
                'limitations',
                QuestionType::Limitations,
                'Does anything hurt or limit you?',
                'Your coach works around these and says how. Skip this if nothing does.',
                false,
                Question::optionsFrom(Limitation::cases()),
                maxLength: self::NOTE_LENGTH,
            ),
            new Question(
                'excluded_exercises',
                QuestionType::Exercises,
                'Any exercises you will not do?',
                'These never appear in your program.',
                false,
                max: 30,
            ),
            new Question(
                'favourite_exercises',
                QuestionType::Exercises,
                'Any exercises you love?',
                'Your coach keeps these in where they fit.',
                false,
                max: 10,
            ),
            new Question(
                'focus',
                QuestionType::Multi,
                'Anything to focus on?',
                'Up to two areas get a little extra work.',
                false,
                Question::optionsFrom(Focus::cases()),
                max: 2,
            ),
            new Question(
                'cardio',
                QuestionType::Single,
                'Any extra cardio?',
                'On top of what your goal includes. A finish fits inside your session time. Easy sessions are optional, on days you are not training.',
                true,
                Question::optionsFrom(Cardio::cases()),
            ),
            new Question(
                'units',
                QuestionType::Single,
                'Weights in pounds or kilograms?',
                'How weights are shown. You can change it later.',
                true,
                Question::optionsFrom(WeightUnit::cases()),
            ),
            new Question(
                'notes',
                QuestionType::Text,
                'Anything else your coach should know?',
                'Passed to your coach as you write it.',
                false,
                maxLength: self::NOTES_LENGTH,
            ),
        ];
    }
}
