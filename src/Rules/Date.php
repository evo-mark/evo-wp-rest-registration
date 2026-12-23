<?php

namespace EvoWpRestRegistration\Rules;

use DateTimeInterface;
use EvoWpRestRegistration\RuleContextDto;

class Date implements ValidationRuleInterface
{
    public function validate(RuleContextDto $ctx): ?string
    {
        $value = $ctx->value;

        if ($value instanceof DateTimeInterface) {
            return null;
        }

        try {
            if ((!is_string($value) && !is_numeric($value)) || strtotime($value) === false) {
                return 'date';
            }
        } catch (\Exception) {
            return 'date';
        }

        $date = date_parse($value);

        return checkdate($date['month'], $date['day'], $date['year']) ? null : 'date';
    }
}
