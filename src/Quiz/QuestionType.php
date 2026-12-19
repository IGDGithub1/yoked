<?php

declare(strict_types=1);

namespace Yoked\Quiz;

/**
 * The kind of answer a question takes. The app picks a screen layout from it; the server
 * picks the check.
 *
 *   single       one option's value (a string)
 *   number       one option's value (an integer)
 *   multi        a list of option values, at most `max`
 *   weekdays     a list of weekday values
 *   equipment    a list of equipment values, offered in groups
 *   limitations  { "areas": [option values], "note": "free text" }
 *   exercises    a list of programmable exercise slugs, at most `max`
 *   text         free text, at most `max_length` characters
 *
 * The profile's own (docs/specs/profile.md), stored in metric and shown in the account's units:
 *   year         a year, between `min` and `max`
 *   height       centimetres, to one decimal
 *   weight       kilograms, to two decimals; or "none" when the question offers it
 *   macros       { "style": option value, "own": { calories, protein, carbs, fat } for "own" }
 */
enum QuestionType: string
{
    case Single = 'single';
    case Number = 'number';
    case Multi = 'multi';
    case Weekdays = 'weekdays';
    case Equipment = 'equipment';
    case Limitations = 'limitations';
    case Exercises = 'exercises';
    case Text = 'text';
    case Year = 'year';
    case Height = 'height';
    case Weight = 'weight';
    case Macros = 'macros';
}
