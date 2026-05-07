<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Evaluators;

use ArrayAccess;
use Kevintherm\Exprc\Ast\ComparisonNode;
use Kevintherm\Exprc\Ast\IdentifierNode;
use Kevintherm\Exprc\Ast\LogicalNode;
use Kevintherm\Exprc\Ast\Node;
use Kevintherm\Exprc\Ast\NotNode;
use Kevintherm\Exprc\EvaluatorInterface;
use Kevintherm\Exprc\Exceptions\EvaluatorException;
use Traversable;

class InMemoryEvaluator implements EvaluatorInterface
{
    /**
     * @param array<string|int, mixed> $record
     */
    public function __construct(protected readonly array $record)
    {
    }

    /**
     * Fluent factory that returns an evaluator configured with a specific record.
     *
     * @param array<string|int, mixed> $record
     */
    public static function for(array $record): self
    {
        return new self($record);
    }

    /**
     * Backward-compatible one-shot API.
     *
     * @param array<string|int, mixed> $record
     */
    public static function match(array $record, Node $ast): mixed
    {
        return self::for($record)->evaluate($ast);
    }

    public function evaluate(Node $node): mixed
    {
        $this->beforeProcessNode($node);
        $result = $this->evaluateNode($node);
        $this->afterProcessNode($node, $result);

        return $result;
    }

    public function beforeProcessNode(Node $node): void
    {
    }

    public function afterProcessNode(Node $node, mixed $result): void
    {
    }

    protected function evaluateNode(Node $node): bool
    {
        if ($node instanceof LogicalNode) {
            $left = $this->evaluateNode($node->left);
            $right = $this->evaluateNode($node->right);

            return strtoupper($node->operator) === 'AND'
                ? ($left && $right)
                : ($left || $right);
        }

        if ($node instanceof NotNode) {
            return !$this->evaluateNode($node->node);
        }

        if ($node instanceof ComparisonNode) {
            return $this->evaluateComparison($node);
        }

        if ($node instanceof \Kevintherm\Exprc\Ast\NullComparisonNode) {
            return $this->evaluateNullComparison($node);
        }

        throw new EvaluatorException('Unknown AST node received by InMemoryEvaluator.');
    }

    protected function evaluateNullComparison(\Kevintherm\Exprc\Ast\NullComparisonNode $node): bool
    {
        $resolvedValues = $this->resolveFieldValues($this->record, $node->field);

        if ($resolvedValues === []) {
             // If field doesn't exist, it's effectively null for 'IS NULL' check
             return !$node->isNot;
        }

        foreach ($resolvedValues as $value) {
            $isNull = ($value === null);
            if ($node->isNot ? !$isNull : $isNull) {
                return true;
            }
        }

        return false;
    }

    protected function evaluateComparison(ComparisonNode $node): bool
    {
        $operator = strtoupper($node->operator);
        $resolvedValues = $this->resolveFieldValues($this->record, $node->field);

        if ($resolvedValues === []) {
            return false;
        }

        $matches = [];
        foreach ($resolvedValues as $resolvedValue) {
            $matches[] = $this->applyOperator($resolvedValue, $operator, $node->value);
        }

        if ($this->isUniversalOperator($operator)) {
            foreach ($matches as $matched) {
                if (!$matched) {
                    return false;
                }
            }

            return true;
        }

        foreach ($matches as $matched) {
            if ($matched) {
                return true;
            }
        }

        return false;
    }

    private function isUniversalOperator(string $operator): bool
    {
        return in_array($operator, ['!=', 'NOT IN', 'NOT LIKE', 'NOT CONTAINS'], true);
    }

    /**
     * @param string|int|float|bool|null|array<int, mixed>|Node $expected
     */
    protected function applyOperator(mixed $actual, string $operator, string|int|float|bool|null|array|Node $expected): bool
    {
        if ($expected instanceof IdentifierNode) {
            $resolved = $this->resolveFieldValues($this->record, $expected->name);
            $expected = $resolved !== [] ? $resolved[0] : null;
        }

        return match ($operator) {
            '=' => $this->equals($actual, $expected),
            '!=' => !$this->equals($actual, $expected),
            '>' => $this->compareNumeric($actual, $expected, '>'),
            '>=' => $this->compareNumeric($actual, $expected, '>='),
            '<' => $this->compareNumeric($actual, $expected, '<'),
            '<=' => $this->compareNumeric($actual, $expected, '<='),
            'LIKE' => is_string($expected) && $this->likeMatch((string) $actual, $expected),
            'NOT LIKE' => is_string($expected) && !$this->likeMatch((string) $actual, $expected),
            'IN' => is_array($expected) && $this->isIn($actual, $expected),
            'NOT IN' => is_array($expected) && !$this->isIn($actual, $expected),
            'CONTAINS' => $this->contains($actual, $expected),
            'NOT CONTAINS' => !$this->contains($actual, $expected),
            default => throw new EvaluatorException(sprintf('Unsupported operator "%s".', $operator)),
        };
    }

    private function equals(mixed $left, mixed $right): bool
    {
        if ($this->isNumericLike($left) && $this->isNumericLike($right)) {
            return (float) $left == (float) $right;
        }

        return $left === $right;
    }

    private function compareNumeric(mixed $left, mixed $right, string $operator): bool
    {
        if (!$this->isNumericLike($left) || !$this->isNumericLike($right)) {
            return false;
        }

        $lhs = (float) $left;
        $rhs = (float) $right;

        return match ($operator) {
            '>' => $lhs > $rhs,
            '>=' => $lhs >= $rhs,
            '<' => $lhs < $rhs,
            '<=' => $lhs <= $rhs,
            default => false,
        };
    }

    private function isNumericLike(mixed $value): bool
    {
        if (is_int($value) || is_float($value)) {
            return true;
        }

        return is_string($value) && is_numeric(trim($value));
    }

    protected function likeMatch(string $subject, string $pattern): bool
    {
        $regex = '/^' . str_replace(['%', '_'], ['.*', '.'], preg_quote($pattern, '/')) . '$/i';
        return preg_match($regex, $subject) === 1;
    }

    /**
     * @param array<int, mixed> $set
     */
    private function isIn(mixed $actual, array $set): bool
    {
        foreach ($set as $candidate) {
            if ($this->equals($actual, $candidate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string|int|float|bool|null|array<int, mixed> $needle
     */
    private function contains(mixed $haystack, string|int|float|bool|null|array $needle): bool
    {
        if (is_array($haystack) || $haystack instanceof Traversable) {
            $values = $this->iterableToList($haystack);

            if (is_array($needle)) {
                foreach ($needle as $item) {
                    if (!$this->isIn($item, $values)) {
                        return false;
                    }
                }

                return true;
            }

            return $this->isIn($needle, $values);
        }

        if (is_string($haystack)) {
            if (is_array($needle)) {
                foreach ($needle as $item) {
                    if (!is_scalar($item) && $item !== null) {
                        return false;
                    }

                    if (stripos($haystack, (string) $item) === false) {
                        return false;
                    }
                }

                return true;
            }

            if (!is_scalar($needle) && $needle !== null) {
                return false;
            }

            return stripos($haystack, (string) $needle) !== false;
        }

        return false;
    }

    /**
     * @param array<string|int, mixed>|object $source
     * @return array<int, mixed>
     */
    protected function resolveFieldValues(array|object $source, string $field): array
    {
        $segments = $this->parseFieldSegments($field);
        $candidates = [$source];

        foreach ($segments as $segment) {
            $next = [];

            foreach ($candidates as $candidate) {
                if ($segment === '*') {
                    foreach ($this->iterableToList($candidate) as $item) {
                        $next[] = $item;
                    }

                    continue;
                }

                $found = false;
                $value = $this->readSegment($candidate, $segment, $found);
                if ($found) {
                    $next[] = $value;
                }
            }

            $candidates = $next;
            if ($candidates === []) {
                return [];
            }
        }

        return $candidates;
    }

    /**
     * @return array<int, string|int>
     */
    private function parseFieldSegments(string $field): array
    {
        $segments = [];
        $buffer = '';
        $length = strlen($field);

        for ($i = 0; $i < $length; $i++) {
            $char = $field[$i];

            if ($char === '.') {
                if ($buffer !== '') {
                    $segments[] = $buffer;
                    $buffer = '';
                }

                continue;
            }

            if ($char === '[') {
                if ($buffer !== '') {
                    $segments[] = $buffer;
                    $buffer = '';
                }

                $end = strpos($field, ']', $i);
                if ($end === false) {
                    throw new EvaluatorException(sprintf('Unclosed bracket notation in field "%s".', $field));
                }

                $inner = trim(substr($field, $i + 1, $end - $i - 1));
                if ($inner === '*') {
                    $segments[] = '*';
                } elseif ($inner !== '') {
                    $segments[] = $this->normalizeBracketKey($inner);
                }

                $i = $end;
                continue;
            }

            $buffer .= $char;
        }

        if ($buffer !== '') {
            $segments[] = $buffer;
        }

        return $segments;
    }

    private function normalizeBracketKey(string $raw): string|int
    {
        $value = $raw;

        if (
            strlen($raw) >= 2
            && (($raw[0] === '\'' && $raw[strlen($raw) - 1] === '\'')
            || ($raw[0] === '"' && $raw[strlen($raw) - 1] === '"'))
        ) {
            $value = substr($raw, 1, -1);
            $value = str_replace(['\\' . $raw[0], '\\\\'], [$raw[0], '\\'], $value);
        }

        if (preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }

        return $value;
    }

    /**
     * @param string|int $segment
     */
    private function readSegment(mixed $candidate, string|int $segment, bool &$found): mixed
    {
        $found = false;

        if (is_array($candidate) && array_key_exists($segment, $candidate)) {
            $found = true;
            return $candidate[$segment];
        }

        if ($candidate instanceof ArrayAccess && $candidate->offsetExists($segment)) {
            $found = true;
            return $candidate[$segment];
        }

        if (is_object($candidate)) {
            $name = (string) $segment;

            if (property_exists($candidate, $name)) {
                $found = true;
                return $candidate->{$name};
            }

            $getter = 'get' . str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $name)));
            if (method_exists($candidate, $getter)) {
                $found = true;
                return $candidate->{$getter}();
            }

            if ($candidate instanceof Traversable) {
                $asArray = iterator_to_array($candidate, true);
                if (array_key_exists($segment, $asArray)) {
                    $found = true;
                    return $asArray[$segment];
                }
            }
        }

        return null;
    }

    /**
     * @return array<int, mixed>
     */
    private function iterableToList(mixed $value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }

        if ($value instanceof Traversable) {
            return array_values(iterator_to_array($value, false));
        }

        if (is_object($value)) {
            return array_values(get_object_vars($value));
        }

        return [];
    }
}
