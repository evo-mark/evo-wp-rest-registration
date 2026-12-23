<?php

namespace EvoWpRestRegistration;

class Rule
{
    protected string $type;
    protected array $args;

    public function __construct(string $type, array $args)
    {
        $this->type = $type;
        $this->args = $args;
    }

    public function validate(mixed $value): ?string
    {
        switch ($this->type) {
            case "enum":
                $class = $this->args['class'];
                // Only backed enums can be matched against a request value
                if (enum_exists($class) === false || !is_subclass_of($class, \BackedEnum::class)) {
                    return "enum_invalid";
                }
                if (!is_string($value) && !is_int($value)) {
                    return "enum_invalid_value";
                }
                try {
                    $match = $class::tryFrom($value);
                } catch (\TypeError) {
                    // e.g. a non-numeric string for an int-backed enum
                    return "enum_invalid_value";
                }
                return $match === null ? "enum_invalid_value" : null;
            default:
                return null;
        };
    }

    public static function enum(string $class)
    {
        return new static(type: 'enum', args: ['class' => $class]);
    }
}
