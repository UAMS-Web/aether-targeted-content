<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\TargetedContent\Conditions;

/**
 * How a row's conditions combine: every one must match, or any one may.
 */
enum Combinator: string
{
    /** Every condition must match. */
    case All = 'all';

    /** At least one condition must match. */
    case Any = 'any';
}
