<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Resolvers;

use RuntimeException;

final class CollectionFieldResolver implements FieldResolverInterface
{
    /**
     * @param array<string, string> $fieldMap
     * @param array<string, scalar|null> $variables
     */
    public function __construct(
        private readonly ?string $tableAlias = null,
        private readonly array $fieldMap = [],
        private readonly array $variables = [],
    ) {
    }

    public function resolve(string $field): string
    {
        if (str_starts_with($field, '@') && array_key_exists($field, $this->variables)) {
            return (string) $this->variables[$field];
        }

        $resolved = $this->fieldMap[$field] ?? $this->toLaravelJsonPath($field);
        $resolved = $this->substituteVariables($resolved);

        if ($this->tableAlias !== null && $this->shouldPrefix($resolved)) {
            $resolved = $this->prefixField($resolved);
        }

        return $resolved;
    }

    private function substituteVariables(string $value): string
    {
        $result = preg_replace_callback('/@[A-Za-z0-9_.]+/', function (array $matches): string {
            $key = $matches[0];
            if (!array_key_exists($key, $this->variables)) {
                return $key;
            }

            return (string) $this->variables[$key];
        }, $value);

        return $result ?? $value;
    }

    private function shouldPrefix(string $field): bool
    {
        if ($this->tableAlias === null || $this->tableAlias === '') {
            return false;
        }

        if (str_starts_with($field, $this->tableAlias . '.')) {
            return false;
        }

        if (str_contains($field, '(') || str_contains($field, ')')) {
            return false;
        }

        if (str_contains($field, '.')) {
            return false;
        }

        return true;
    }

    private function prefixField(string $field): string
    {
        if ($this->tableAlias === null || $this->tableAlias === '') {
            return $field;
        }

        if (str_contains($field, '->')) {
            [$base, $path] = explode('->', $field, 2);

            if (str_contains($base, '.')) {
                return $field;
            }

            return $this->tableAlias . '.' . $base . '->' . $path;
        }

        return $this->tableAlias . '.' . $field;
    }

    private function toLaravelJsonPath(string $field): string
    {
        $segments = $this->parseFieldSegments($field);
        if ($segments === []) {
            throw new RuntimeException('Field cannot be empty.');
        }

        $base = (string) array_shift($segments);
        if ($segments === []) {
            return $base;
        }

        $path = [];
        foreach ($segments as $segment) {
            if ($segment === '*') {
                continue;
            }

            $path[] = (string) $segment;
        }

        if ($path === []) {
            return $base;
        }

        return $base . '->' . implode('->', $path);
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
                    throw new RuntimeException(sprintf('Unclosed bracket notation in field "%s".', $field));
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
}
