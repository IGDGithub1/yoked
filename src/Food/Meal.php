<?php

declare(strict_types=1);

namespace Yoked\Food;

/** The four meals a day is split into, in the order they are shown. */
enum Meal: string
{
    case Breakfast = 'breakfast';
    case Lunch = 'lunch';
    case Dinner = 'dinner';
    case Snacks = 'snacks';
}
