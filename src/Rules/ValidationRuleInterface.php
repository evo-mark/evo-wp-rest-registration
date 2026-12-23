<?php

namespace EvoWpRestRegistration\Rules;

use EvoWpRestRegistration\RuleContextDto;

interface ValidationRuleInterface
{
    /** @return string|null error key from ValidationMessages, or null on pass */
    public function validate(RuleContextDto $ctx): ?string;
}
