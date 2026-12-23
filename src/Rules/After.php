<?php

namespace EvoWpRestRegistration\Rules;

/**
 * The field must be a date after the given date or field, e.g. "after:start_date".
 *
 * @see DateComparison for how the argument is resolved.
 */
class After extends DateComparison
{
    protected function errorKey(): string
    {
        return 'after';
    }

    protected function compare(int $value, int $target): bool
    {
        return $value > $target;
    }
}
