<?php

declare(strict_types=1);

namespace Yoked\Food;

/** Where a logged food came from. */
enum Source: string
{
    /** Typed in the person's own words and looked up by Claude. */
    case Search = 'search';
    /** Scanned, or its barcode typed. */
    case Barcode = 'barcode';
    /** One tap from the foods they eat often, or a favourite. */
    case Usual = 'usual';
    /** A name, a serving and the numbers, entered by the person. */
    case Hand = 'hand';
    /** Calories only (and macros if known), with no serving to speak of. */
    case Quick = 'quick';
}
