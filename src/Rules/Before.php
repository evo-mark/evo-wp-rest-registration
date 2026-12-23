<?php

namespace EvoWpRestRegistration\Rules;

/**
 * The field must be a date before the given date or field, e.g. "before:end_date".
 *
 * @see DateComparison for how the argument is resolved.
 */
class Before extends DateComparison
{
    protected function errorKey(): string
    {
        return 'before';
    }

    protected function compare(int $value, int $target): bool
    {
        return $value < $target;
    }
}
