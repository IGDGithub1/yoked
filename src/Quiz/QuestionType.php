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
}
