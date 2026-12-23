<?php

namespace EvoWpRestRegistration\Rules;

/**
 * The field must be a date on or before the given date or field, e.g. "before_or_equal:today".
 *
 * @see DateComparison for how the argument is resolved.
 */
class BeforeOrEqual extends DateComparison
{
    protected function errorKey(): string
    {
        return 'before_or_equal';
    }

    protected function compare(int $value, int $target): bool
    {
        return $value <= $target;
    }
}
