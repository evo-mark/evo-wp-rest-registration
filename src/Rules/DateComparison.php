<?php

namespace EvoWpRestRegistration\Rules;

use DateTimeInterface;
use EvoWpRestRegistration\RuleContextDto;

/**
 * Base for rules that compare the field's date against another date.
 *
 * The rule's first argument is either the name of another request parameter
 * (e.g. "after:start_date"), whose value is used, or any string strtotime()
 * understands (e.g. "after:tomorrow", "before:2027-01-01").
 */
abstract class DateComparison implements ValidationRuleInterface
{
    /** Error key from ValidationMessages, also used as the rule name. */
    abstract protected function errorKey(): string;

    /** Whether $value passes when compared with $target (both Unix timestamps). */
    abstract protected function compare(int $value, int $target): bool;

    public function validate(RuleContextDto $ctx): ?string
    {
        $value = $this->toTimestamp($ctx->value);
        $target = $this->resolveTarget($ctx);

        if ($value === null || $target === null || !$this->compare($value, $target)) {
            return $this->errorKey();
        }

        return null;
    }

    private function resolveTarget(RuleContextDto $ctx): ?int
    {
        // Arguments are split on commas, so rejoin them for dates like "Jan 1, 2027"
        $argument = trim(implode(',', $ctx->arguments));
        if ($argument === '') {
            return null;
        }

        // A matching request parameter takes priority over a strtotime() string
        if ($ctx->request->has_param($argument)) {
            return $this->toTimestamp($ctx->request->get_param($argument));
        }

        return $this->toTimestamp($argument);
    }

    private function toTimestamp(mixed $value): ?int
    {
        if ($value instanceof DateTimeInterface) {
            return $value->getTimestamp();
        }

        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        $timestamp = strtotime($value);
        return $timestamp === false ? null : $timestamp;
    }
}
