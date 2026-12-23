<?php

namespace EvoWpRestRegistration;

use WP_REST_Request;

/**
 * Everything a rule class needs to validate a single field: the field's
 * name and value, the rule's arguments, the request, and the field's other rules.
 */
class RuleContextDto
{
    /**
     * @param string          $param     Name of the request parameter being validated, e.g. "email".
     * @param mixed           $value     The parameter's value after Validation::prepareValue(): "null" becomes
     *                                   null, it is cast according to the "array", "boolean" or "string" rules,
     *                                   then passed through the PREPARE_VALIDATION_VALUE filter.
     *                                   For file fields this is the uploaded file's array.
     * @param string[]        $arguments The rule's arguments, from the text after the colon, split on commas,
     *                                   e.g. "in:a,b,c" gives ["a", "b", "c"]. Empty when there are none.
     * @param WP_REST_Request $request   The current request, for rules that check other parameters
     *                                   or uploaded files (e.g. "confirmed", "file").
     * @param array<string|Rule> $ruleSet Every rule declared for this parameter, so a rule can change
     *                                   its behaviour based on the others (e.g. "min" checks for "string").
     */
    public function __construct(
        public readonly string $param,
        public readonly mixed $value,
        public readonly array $arguments,
        public readonly WP_REST_Request $request,
        public readonly array $ruleSet,
    ) {}
}
