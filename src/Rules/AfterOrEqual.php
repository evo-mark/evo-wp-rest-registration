<?php

namespace EvoWpRestRegistration\Rules;

/**
 * The field must be a date on or after the given date or field, e.g. "after_or_equal:today".
 *
 * @see DateComparison for how the argument is resolved.
 */
class AfterOrEqual extends DateComparison
{
    protected function errorKey(): string
    {
        return 'after_or_equal';
    }

    protected function compare(int $value, int $target): bool
    {
        return $value >= $target;
    }
}
