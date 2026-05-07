<?php

declare(strict_types=1);

namespace Kevintherm\Exprc;

use Kevintherm\Exprc\Exceptions\LexerException;

/**
 * Lexer for the Exprkit rule engine.
 *
 * It tokenizes a rule string into an array of tokens for the parser to consume.
 * Supports structural tokens, logical operators, comparison operators, and values.
 */
class Lexer
{
    public const T_LPAREN = 'LPAREN';
    public const T_RPAREN = 'RPAREN';
    public const T_LBRACKET = 'LBRACKET';
    public const T_RBRACKET = 'RBRACKET';
    public const T_COMMA = 'COMMA';
    public const T_DOT = 'DOT';
    public const T_AND = 'AND';
    public const T_OR = 'OR';
    public const T_NOT = 'NOT';
    public const T_IS = 'IS';
    public const T_OPERATOR = 'OPERATOR';
    public const T_IDENTIFIER = 'IDENTIFIER';
    public const T_VALUE = 'VALUE';
    public const T_ARRAY_START = 'ARRAY_START';
    public const T_ARRAY_END = 'ARRAY_END';
    public const T_EOF = 'EOF';

    public function __construct(
        protected readonly TokenRegistry $registry = new TokenRegistry()
    ) {
    }

    /**
     * Tokenize an input string into an array of tokens.
     *
     * @param string $input The rule string to tokenize.
     * @return array<int, array{type: string, value: mixed, position: int}> The generated tokens.
     * @throws \Kevintherm\Exprc\Exceptions\LexerException If an unexpected character is encountered.
     */
    public function tokenize(string $input): array
    {
        $tokens = [];
        $cursor = 0;
        $length = strlen($input);

        while ($cursor < $length) {
            $char = $input[$cursor];

            if (ctype_space($char)) {
                $cursor++;
                continue;
            }

            // Extension hook
            $custom = $this->tokenizeCustom($input, $cursor);
            if ($custom !== null) {
                $tokens[] = $custom;
                continue;
            }

            $position = $cursor;

            if ($cursor + 4 < $length && strtolower(substr($input, $cursor, 3)) === 'is' && ctype_space($input[$cursor + 2])) {
                $lookahead = substr($input, $cursor + 3);
                if (strtolower(substr($lookahead, 0, 4)) === 'null' && (strlen($lookahead) === 4 || !ctype_alnum($lookahead[4]))) {
                     $tokens[] = $this->token(self::T_OPERATOR, 'IS NULL', $position);
                     $cursor += 7;
                     continue;
                }
                if (strtolower(substr($lookahead, 0, 8)) === 'not null' && (strlen($lookahead) === 8 || !ctype_alnum($lookahead[8]))) {
                     $tokens[] = $this->token(self::T_OPERATOR, 'IS NOT NULL', $position);
                     $cursor += 11;
                     continue;
                }
            }

            if ($cursor + 1 < $length) {
                $twoChar = $char . $input[$cursor + 1];
                if (in_array($twoChar, ['!=', '>=', '<='], true)) {
                    $tokens[] = $this->token(self::T_OPERATOR, $twoChar, $position);
                    $cursor += 2;
                    continue;
                }
            }

            if (in_array($char, ['=', '>', '<'], true)) {
                $tokens[] = $this->token(self::T_OPERATOR, $char, $position);
                $cursor++;
                continue;
            }

            if ($char === '(') {
                $tokens[] = $this->token(self::T_LPAREN, '(', $position);
                $cursor++;
                continue;
            }

            if ($char === ')') {
                $tokens[] = $this->token(self::T_RPAREN, ')', $position);
                $cursor++;
                continue;
            }

            if ($char === '[') {
                $tokens[] = $this->token(self::T_LBRACKET, '[', $position);
                $cursor++;
                continue;
            }

            if ($char === ']') {
                $tokens[] = $this->token(self::T_RBRACKET, ']', $position);
                $cursor++;
                continue;
            }

            if ($char === ',') {
                $tokens[] = $this->token(self::T_COMMA, ',', $position);
                $cursor++;
                continue;
            }

            if ($char === '.') {
                $tokens[] = $this->token(self::T_DOT, '.', $position);
                $cursor++;
                continue;
            }

            if ($char === '\'' || $char === '"') {
                $tokens[] = $this->token(self::T_VALUE, $this->parseQuotedString($input, $cursor), $position);
                continue;
            }

            if (($char === '-' && $cursor + 1 < $length && ctype_digit($input[$cursor + 1])) || ctype_digit($char)) {
                $tokens[] = $this->token(self::T_VALUE, $this->parseNumber($input, $cursor), $position);
                continue;
            }

            if ($char === '*') {
                $tokens[] = $this->token(self::T_IDENTIFIER, '*', $position);
                $cursor++;
                continue;
            }

            if (ctype_alpha($char) || $char === '_') {
                $word = $this->parseWordOrIdentifier($input, $cursor);
                $upper = strtoupper($word);
                $isSimpleWord = !$this->containsPathSyntax($word);

                if ($isSimpleWord && $upper === 'IS') {
                    $peek = ltrim(substr($input, $cursor));
                    $upperPeek = strtoupper($peek);
                    if (str_starts_with($upperPeek, 'NULL')) {
                        while ($cursor < $length && ctype_space($input[$cursor])) { $cursor++; }
                        $this->parseWordOrIdentifier($input, $cursor); // consume NULL
                        $tokens[] = $this->token(self::T_OPERATOR, 'IS NULL', $position);
                        continue;
                    }
                    if (str_starts_with($upperPeek, 'NOT')) {
                        $savedCursor = $cursor;
                        while ($cursor < $length && ctype_space($input[$cursor])) { $cursor++; }
                        $this->parseWordOrIdentifier($input, $cursor); // consume NOT
                        $peekNext = ltrim(substr($input, $cursor));
                        if (str_starts_with(strtoupper($peekNext), 'NULL')) {
                            while ($cursor < $length && ctype_space($input[$cursor])) { $cursor++; }
                            $this->parseWordOrIdentifier($input, $cursor); // consume NULL
                            $tokens[] = $this->token(self::T_OPERATOR, 'IS NOT NULL', $position);
                            continue;
                        }
                        $cursor = $savedCursor; // backtrack
                    }
                }

                if ($isSimpleWord && $upper === 'NOT') {
                    $negatedOperator = $this->consumeNegatedOperator($input, $cursor);
                    if ($negatedOperator !== null) {
                        $tokens[] = $this->token(self::T_OPERATOR, $negatedOperator, $position);
                        continue;
                    }

                    $tokens[] = $this->token(self::T_NOT, 'NOT', $position);
                    continue;
                }

                if ($isSimpleWord && in_array($upper, ['AND', 'OR'], true)) {
                    $tokens[] = $this->token($upper, $upper, $position);
                    continue;
                }

                if ($isSimpleWord && in_array($upper, ['LIKE', 'IN', 'CONTAINS'], true)) {
                    $tokens[] = $this->token(self::T_OPERATOR, $upper, $position);
                    continue;
                }

                if ($isSimpleWord && in_array($upper, ['TRUE', 'FALSE', 'NULL'], true)) {
                    $tokens[] = $this->token(self::T_VALUE, $this->normalizeLiteral($upper), $position);
                    continue;
                }

                $tokens[] = $this->token(self::T_IDENTIFIER, $word, $position);
                continue;
            }

            throw new LexerException(sprintf('Unexpected character "%s" at position %d.', $char, $position));
        }

        $tokens[] = $this->token(self::T_EOF, null, $length);

        return $tokens;
    }

    /**
     * @return array{type: string, value: mixed, position: int}
     */
    private function token(string $type, mixed $value, int $position): array
    {
        return [
            'type' => $type,
            'value' => $value,
            'position' => $position,
        ];
    }

    private function containsPathSyntax(string $word): bool
    {
        return strpbrk($word, ".[]'\"") !== false;
    }

    private function normalizeLiteral(string $upper): bool|null
    {
        if ($upper === 'TRUE') {
            return true;
        }

        if ($upper === 'FALSE') {
            return false;
        }

        return null;
    }

    private function consumeNegatedOperator(string $input, int &$cursor): ?string
    {
        $length = strlen($input);
        $peek = $cursor;

        while ($peek < $length && ctype_space($input[$peek])) {
            $peek++;
        }

        if ($peek >= $length || !ctype_alpha($input[$peek])) {
            return null;
        }

        $start = $peek;
        while ($peek < $length && (ctype_alpha($input[$peek]) || $input[$peek] === '_')) {
            $peek++;
        }

        $candidate = strtoupper(substr($input, $start, $peek - $start));
        if (!in_array($candidate, ['IN', 'LIKE', 'CONTAINS'], true)) {
            return null;
        }

        $cursor = $peek;

        return 'NOT ' . $candidate;
    }

    /**
     * Override in subclasses to intercept characters before the default lexer logic.
     * Return a token array or null to fall through to the default handling.
     *
     * @return array{type: string, value: mixed, position: int}|null
     */
    protected function tokenizeCustom(string $input, int &$cursor): ?array
    {
        return null;
    }

    protected function parseQuotedString(string $input, int &$cursor): string
    {
        $quote = $input[$cursor];
        $cursor++;

        $length = strlen($input);
        $value = '';

        while ($cursor < $length) {
            $char = $input[$cursor];

            if ($char === '\\') {
                if ($cursor + 1 >= $length) {
                    throw new LexerException('Unterminated escape sequence in quoted string.');
                }

                $value .= $this->decodeEscapeSequence($input[$cursor + 1]);
                $cursor += 2;
                continue;
            }

            if ($char === $quote) {
                $cursor++;
                return $value;
            }

            $value .= $char;
            $cursor++;
        }

        throw new LexerException('Unterminated quoted string literal.');
    }

    private function decodeEscapeSequence(string $char): string
    {
        return match ($char) {
            'n' => "\n",
            'r' => "\r",
            't' => "\t",
            '\\' => '\\',
            '\'' => '\'',
            '"' => '"',
            default => $char,
        };
    }

    private function parseNumber(string $input, int &$cursor): int|float
    {
        $start = $cursor;
        $length = strlen($input);

        if ($input[$cursor] === '-') {
            $cursor++;
        }

        while ($cursor < $length && ctype_digit($input[$cursor])) {
            $cursor++;
        }

        $isFloat = false;
        if (
            $cursor < $length
            && $input[$cursor] === '.'
            && $cursor + 1 < $length
            && ctype_digit($input[$cursor + 1])
        ) {
            $isFloat = true;
            $cursor++;

            while ($cursor < $length && ctype_digit($input[$cursor])) {
                $cursor++;
            }
        }

        $raw = substr($input, $start, $cursor - $start);

        if ($isFloat) {
            return (float) $raw;
        }

        return (int) $raw;
    }

    protected function parseWordOrIdentifier(string $input, int &$cursor): string
    {
        $start = $cursor;
        $length = strlen($input);
        $bracketDepth = 0;
        $quote = null;

        while ($cursor < $length) {
            $char = $input[$cursor];

            if ($quote !== null) {
                if ($char === '\\') {
                    $cursor += 2;
                    continue;
                }

                if ($char === $quote) {
                    $quote = null;
                }

                $cursor++;
                continue;
            }

            if ($char === '\'' || $char === '"') {
                if ($bracketDepth === 0) {
                    break;
                }

                $quote = $char;
                $cursor++;
                continue;
            }

            if ($char === '[') {
                $bracketDepth++;
                $cursor++;
                continue;
            }

            if ($char === ']') {
                if ($bracketDepth === 0) {
                    break;
                }

                $bracketDepth--;
                $cursor++;
                continue;
            }

            if ($bracketDepth === 0 && (ctype_space($char) || str_contains('(),=<>!', $char))) {
                break;
            }

            if (
                $bracketDepth === 0
                && !ctype_alnum($char)
                && !in_array($char, ['_', '.'], true)
            ) {
                break;
            }

            $cursor++;
        }

        if ($bracketDepth !== 0 || $quote !== null) {
            throw new LexerException(sprintf('Malformed identifier near position %d.', $start));
        }

        return substr($input, $start, $cursor - $start);
    }
}
