<?php

namespace EvoWpRestRegistration;

use WP_REST_Request;

class ValidationRule
{
    private string|Rule $definition;
    private array $arguments;
    private $messageCentre;
    private $param;
    private $value;
    private WP_REST_Request $request;
    public $error;
    public bool $skip = false;
    public array $ruleSet;

    private const RULES = [
        'date' => Rules\Date::class,
        'before' => Rules\Before::class,
        'beforeOrEqual' => Rules\BeforeOrEqual::class,
        'after' => Rules\After::class,
        'afterOrEqual' => Rules\AfterOrEqual::class,
    ];

    public function __construct($ruleItem, $param, $value, $messageCentre, $request, $ruleSet)
    {
        $this->definition = $this->resolveDefinition($ruleItem);
        $this->arguments = $this->resolveArguments($ruleItem);
        $this->messageCentre = $messageCentre;
        $this->param = $param;
        $this->value = $value;
        $this->request = $request;
        $this->ruleSet = $ruleSet;

        if ($this->definition instanceof Rule) {
            $this->applyError($this->definition->validate($this->value));
            return;
        }

        $class = apply_filters(Hooks::RULES, self::RULES)[$this->definition] ?? null;

        if ($class !== null) {
            $ctx = new RuleContextDto((string) $this->param, $this->value, $this->arguments, $this->request, $this->ruleSet);
            $this->applyError((new $class)->validate($ctx));
        } elseif (method_exists($this, $this->definition)) {
            $this->{$this->definition}();
        }
    }

    private function applyError(?string $error): void
    {
        if (!empty($error)) {
            $this->createError($error);
        }
    }

    private function convertSnakeToCamel(string $str): string
    {
        $words = explode('_', $str);
        $camelCaseString = $words[0];
        for ($i = 1; $i < count($words); $i++) {
            $camelCaseString .= ucfirst($words[$i]);
        }
        return $camelCaseString;
    }

    public function resolveDefinition(string|Rule $ruleItem): string|Rule
    {
        if ($ruleItem instanceof Rule) {
            return $ruleItem;
        }
        $exploded = explode(":", $ruleItem);
        $first = array_shift($exploded);
        return $this->convertSnakeToCamel($first);
    }

    public function resolveArguments(string|Rule $ruleItem): array
    {
        if ($ruleItem instanceof Rule) {
            return [];
        }
        $exploded = explode(":", $ruleItem, 2);
        if (count($exploded) < 2) {
            return [];
        }
        $argString = array_pop($exploded);
        return explode(",", $argString);
    }

    private function required()
    {
        if ($this->request->has_param($this->param) === false || self::isBlank($this->value)) {
            $this->createError('required');
        }
    }

    private function confirmed()
    {
        $confirmKey = $this->param . "_confirmation";
        if (!empty($this->arguments[0])) {
            $confirmKey = $this->arguments[0];
        }

        if ($this->request->has_param($confirmKey) === false) {
            $this->createError("confirmed_none");
        } elseif (!$this->_valuesMatch($this->value, $this->request->get_param($confirmKey))) {
            $this->createError('confirmed');
        }
    }

    /**
     * Compares scalars as strings, since the field's value may have been cast by its
     * other rules (e.g. "string") while the confirmation field arrives as sent
     */
    private function _valuesMatch(mixed $a, mixed $b): bool
    {
        if (is_scalar($a) && is_scalar($b)) {
            return (string) $a === (string) $b;
        }
        return $a === $b;
    }

    private function nullable()
    {
        if (self::isBlank($this->value)) {
            $this->skip = true;
        }
    }

    private function sometimes()
    {
        if ($this->request->has_param($this->param) === false) {
            $this->skip = true;
        }
    }

    private function accepted()
    {
        $acceptedValues = ['yes', 'on', '1', 'true'];

        if (is_bool($this->value)) {
            $accepted = $this->value;
        } else {
            $accepted = $this->_isText($this->value) && in_array(strtolower((string) $this->value), $acceptedValues, true);
        }

        if (!$accepted) {
            $this->createError('accepted');
        }
    }

    private function file()
    {
        if (
            !$this->_isFile($this->param) ||
            !is_array($this->value) ||
            !$this->_valueHasKeys($this->value, ['name', 'type', 'tmp_name', 'size', 'error']) ||
            $this->value['error'] !== UPLOAD_ERR_OK
        ) {
            $this->createError('file');
        }
    }

    private function _isFile($param)
    {
        $files = $this->request->get_file_params();
        $prefix = apply_filters(Hooks::FILE_PREFIX, "", $param, $files, $this->request);
        $param = $prefix . $param;
        return isset($files[$param]);
    }

    /**
     * Whether size rules (min, max) should compare the value's length rather than its numeric value.
     * An explicit "string", "numeric" or "integer" rule decides it. Without one, numeric strings
     * such as "21" are treated as numbers, since REST parameters usually arrive as strings.
     */
    private function _isString($value): bool
    {
        if (in_array('string', $this->ruleSet, true)) {
            return true;
        }

        if (in_array('numeric', $this->ruleSet, true) || in_array('integer', $this->ruleSet, true)) {
            return false;
        }

        return is_string($value) && !is_numeric($value);
    }

    private function extensions()
    {
        if (!is_array($this->value) || !isset($this->value['name']) || !is_string($this->value['name'])) {
            $this->createError('extensions');
            return;
        }

        $extension = strtolower(pathinfo($this->value['name'], PATHINFO_EXTENSION));
        $allowed = array_map(fn($ext) => strtolower(ltrim(trim($ext), '.')), $this->arguments);

        if ($extension === '' || !in_array($extension, $allowed, true)) {
            $this->createError('extensions');
        }
    }

    /**
     * Checks the MIME type detected from the file's contents. The browser-supplied "type"
     * is ignored, since the client controls it.
     */
    private function mimetypes()
    {
        $mime = $this->_detectMimeType($this->value);
        $allowed = array_map(fn($type) => strtolower(trim($type)), $this->arguments);

        if ($mime === null || !in_array(strtolower($mime), $allowed, true)) {
            $this->createError('mimetypes');
        }
    }

    private function _detectMimeType(mixed $file): ?string
    {
        if (!is_array($file) || !isset($file['tmp_name']) || !is_string($file['tmp_name']) || !is_file($file['tmp_name'])) {
            return null;
        }

        if (class_exists(\finfo::class)) {
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        } elseif (function_exists('mime_content_type')) {
            $mime = mime_content_type($file['tmp_name']);
        } else {
            $mime = false;
        }

        return is_string($mime) && $mime !== '' ? $mime : null;
    }

    private function string()
    {
        if (!is_string($this->value)) {
            $this->createError('string');
        }
    }

    private function lowercase()
    {
        if (!$this->_isText($this->value) || strtolower((string) $this->value) !== (string) $this->value) {
            $this->createError('lowercase');
        }
    }

    private function uppercase()
    {
        if (!$this->_isText($this->value) || strtoupper((string) $this->value) !== (string) $this->value) {
            $this->createError('uppercase');
        }
    }

    private function startsWith()
    {
        if (!$this->_isText($this->value)) {
            $this->createError('starts_with');
            return;
        }

        $found = false;
        $needles = is_iterable($this->arguments) ? $this->arguments : [$this->arguments];

        foreach ($needles as $needle) {
            if ((string) $needle !== '' && str_starts_with((string) $this->value, $needle)) {
                $found = true;
                break;
            }
        }

        if (!$found) {
            $this->createError('starts_with');
        }
    }

    private function endsWith()
    {
        if (!$this->_isText($this->value)) {
            $this->createError('ends_with');
            return;
        }

        $found = false;
        $needles = is_iterable($this->arguments) ? $this->arguments : [$this->arguments];

        foreach ($needles as $needle) {
            if ((string) $needle !== '' && str_ends_with((string) $this->value, $needle)) {
                $found = true;
                break;
            }
        }

        if (!$found) {
            $this->createError('ends_with');
        }
    }

    private function alphaUnderscore()
    {
        if ((!is_string($this->value) && !is_numeric($this->value)) || preg_match('/\A[a-zA-Z_]+\z/u', $this->value) === 0) {
            $this->createError('alpha_underscore');
        };
    }

    private function alphaDash()
    {
        if ((!is_string($this->value) && !is_numeric($this->value)) || preg_match('/\A[a-zA-Z-]+\z/u', $this->value) === 0) {
            $this->createError('alpha_dash');
        };
    }

    private function alphaNum()
    {
        if ((!is_string($this->value) && !is_numeric($this->value)) || preg_match('/\A[a-zA-Z0-9]+\z/u', $this->value) === 0) {
            $this->createError('alpha_num');
        };
    }

    private function hexColour()
    {
        if (!is_string($this->value) || preg_match('/^#(?:(?:[0-9a-f]{3}){1,2}|(?:[0-9a-f]{4}){1,2})$/i', $this->value) !== 1) {
            $this->createError('hex_colour');
        }
    }

    private function numeric()
    {
        if (!is_numeric($this->value)) {
            $this->createError('numeric');
        }
    }

    private function min()
    {
        $bound = floatval($this->arguments[0] ?? $this->param);

        if ($this->_isString($this->value)) {
            if (strlen($this->value) < $bound) {
                $this->createError('min');
            }
        } else if ($this->_isFile($this->param)) {
            $value = floatval($this->value['size']) / 1024;
            if ($value < $bound) {
                $this->createError('min_filesize');
            }
        } else {
            $value = floatval($this->value);
            if ($value < $bound) {
                $this->createError('min');
            }
        }
    }

    private function max()
    {
        $bound = floatval($this->arguments[0] ?? $this->param);

        if ($this->_isString($this->value)) {
            if (strlen($this->value) > $bound) {
                $this->createError('max');
            }
        } else if ($this->_isFile($this->param)) {
            $value = floatval($this->value['size']) / 1024;
            if ($value > $bound) {
                $this->createError('max_filesize');
            }
        } else {
            $value = floatval($this->value);
            if ($value > $bound) {
                $this->createError('max');
            }
        }
    }

    private function array()
    {
        if (!is_array($this->value)) {
            $this->createError('array');
        }
    }

    private function in()
    {
        if (!in_array($this->value, $this->arguments)) {
            $this->createError('in');
        }
    }

    private function notIn()
    {
        if (in_array($this->value, $this->arguments)) {
            $this->createError('not_in');
        }
    }

    private function boolean()
    {
        if (!is_bool($this->value)) {
            $this->createError('boolean');
        }
    }

    private function email()
    {
        if (!filter_var($this->value, FILTER_VALIDATE_EMAIL)) {
            $this->createError('email');
        }
    }

    private function json()
    {
        if (!is_string($this->value) || is_null(json_decode($this->value))) {
            $this->createError('json');
        }
    }

    private function url()
    {
        $flags = 0;
        if (in_array('path', $this->arguments, true)) {
            $flags |= FILTER_FLAG_PATH_REQUIRED;
        }
        if (in_array('query', $this->arguments, true)) {
            $flags |= FILTER_FLAG_QUERY_REQUIRED;
        }
        if (!is_string($this->value) || !filter_var($this->value, FILTER_VALIDATE_URL, $flags)) {
            $this->createError('url');
        }
    }

    private function exists()
    {
        global $wpdb;

        $column = $this->_sqlIdentifier($this->arguments[1] ?? $this->param);
        $table = $this->_sqlIdentifier($wpdb->prefix . ($this->arguments[0] ?? ''));

        $prepared = $wpdb->prepare("SELECT COUNT(*) FROM `$table` WHERE `$column` = %s", [$this->value]);

        $count = intval($wpdb->get_var($prepared));
        if ($count === 0) {
            $this->createError('exists');
        }
    }

    private function unique()
    {
        global $wpdb;

        $table = $this->_sqlIdentifier($wpdb->prefix . ($this->arguments[0] ?? ''));
        $column = $this->_sqlIdentifier($this->arguments[1] ?? $this->param);
        $ignore = $this->arguments[2] ?? null;

        if ($ignore) {
            // Ignore the record being updated, identified by the request's "id" parameter
            $prepared = $wpdb->prepare(
                "SELECT COUNT(*) FROM `$table` WHERE `$column` = %s AND `id` != %d",
                [$this->value, intval($this->request->get_param('id'))]
            );
        } else {
            $prepared = $wpdb->prepare("SELECT COUNT(*) FROM `$table` WHERE `$column` = %s", [$this->value]);
        }

        $count = intval($wpdb->get_var($prepared));
        if ($count > 0) {
            $this->createError('unique');
        }
    }

    /**
     * Whether a value counts as empty for "required" and "nullable": null, an empty or
     * whitespace-only string, or an empty array. Unlike empty(), "0", 0 and false are values.
     */
    public static function isBlank(mixed $value): bool
    {
        if (is_null($value)) {
            return true;
        }
        if (is_string($value)) {
            return trim($value) === '';
        }
        if (is_array($value)) {
            return count($value) === 0;
        }
        return false;
    }

    /** Whether a value can be safely treated as text by string rules */
    private function _isText(mixed $value): bool
    {
        return is_string($value) || is_int($value) || is_float($value);
    }

    /** Restricts a table or column name to characters that are safe inside backticks */
    private function _sqlIdentifier(string $name): string
    {
        return preg_replace('/[^A-Za-z0-9_$]/', '', $name);
    }

    private function _valueHasKeys(array $value, array $keys)
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $value)) {
                return false;
            }
        }
        return true;
    }

    private function createError($ruleName)
    {
        $this->error = new \WP_Error('validation_failed', $this->formatMessage($ruleName));
    }

    private function formatMessage(string $ruleName, array $replacers = []): string
    {
        $message = apply_filters(Hooks::PRE_VALIDATION_MESSAGE, $this->messageCentre->messages[$ruleName], $this->param, $ruleName);
        $replacers = array_merge($replacers, ['param' => ucwords(str_replace('_', ' ', $this->param)), 'value' => $this->value, 'args' => implode(", ", $this->arguments)]);
        foreach ($replacers as $key => $replacer) {
            if (is_string($replacer) === false) {
                if (is_array($replacer) && empty($replacer)) {
                    $replacer = "";
                } elseif (is_array($replacer) || is_object($replacer)) {
                    $replacer = json_encode($replacer);
                }
            }
            $message = str_replace("%" . $key . "%", $replacer ?? "", $message);
        }
        return apply_filters(Hooks::VALIDATION_MESSAGE, $message, $this->param, $ruleName);
    }
}
