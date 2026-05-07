<?php

declare(strict_types=1);

namespace Kevintherm\Exprc;

use Kevintherm\Exprc\Ast\ComparisonNode;
use Kevintherm\Exprc\Ast\IdentifierNode;
use Kevintherm\Exprc\Ast\LogicalNode;
use Kevintherm\Exprc\Ast\Node;
use Kevintherm\Exprc\Ast\NotNode;
use Kevintherm\Exprc\Ast\NullComparisonNode;
use Kevintherm\Exprc\Exceptions\LexerException;
use Kevintherm\Exprc\Exceptions\ParserException;

/**
 * Parser for the Exprkit rule engine.
 *
 * It takes tokens from the Lexer and builds an Abstract Syntax Tree (AST) using recursive descent.
 * Implements operator precedence: OR < AND < NOT < Primary.
 */
class Parser
{
    /**
     * @var array<int, array{type: string, value: mixed, position: int}>
     */
    protected array $tokens = [];
    protected int $cursor = 0;

    public function __construct(protected readonly ?\Kevintherm\Exprc\Lexer $lexer = null)
    {
    }

    /**
     * Parse a rule string into an AST.
     *
     * @param string $rule The rule string to parse.
     * @return Node The root AST node.
     * @throws ParserException On grammatical error.
     * @throws LexerException If lexical error occurs.
     */
    public function parse(string $rule): Node
    {
        $lexer = $this->lexer ?? new \Kevintherm\Exprc\Lexer();
        $this->tokens = $lexer->tokenize($rule);
        $this->cursor = 0;

        $node = $this->parseExpression();

        if (!$this->check(\Kevintherm\Exprc\Lexer::T_EOF)) {
            $token = $this->current();
            throw $this->syntaxError($token, 'Unexpected token after end of expression.');
        }

        return $node;
    }

    private function parseExpression(): Node
    {
        return $this->parseOrExpression();
    }

    private function parseOrExpression(): Node
    {
        $node = $this->parseAndExpression();

        while ($this->match(\Kevintherm\Exprc\Lexer::T_OR)) {
            $right = $this->parseAndExpression();
            $node = new LogicalNode('OR', $node, $right);
        }

        return $node;
    }

    private function parseAndExpression(): Node
    {
        $node = $this->parseNotExpression();

        while ($this->match(\Kevintherm\Exprc\Lexer::T_AND)) {
            $right = $this->parseNotExpression();
            $node = new LogicalNode('AND', $node, $right);
        }

        return $node;
    }

    private function parseNotExpression(): Node
    {
        if ($this->match(\Kevintherm\Exprc\Lexer::T_NOT)) {
            return new NotNode($this->parseNotExpression());
        }

        return $this->parsePrimary();
    }

    private function parsePrimary(): Node
    {
        if ($this->match(\Kevintherm\Exprc\Lexer::T_LPAREN)) {
            $expr = $this->parseExpression();
            $this->consume(\Kevintherm\Exprc\Lexer::T_RPAREN, 'Expected ) to close grouped expression.');
            return $expr;
        }

        return $this->parseComparison();
    }

    private function parseComparison(): Node
    {
        $field = $this->parseField();
        $operatorToken = $this->consume(\Kevintherm\Exprc\Lexer::T_OPERATOR, 'Expected comparison operator after field.');

        $operator = strtoupper(trim((string) $operatorToken['value']));

        if ($operator === 'IS NULL' || $operator === 'IS NOT NULL') {
            return new NullComparisonNode($field, $operator === 'IS NOT NULL');
        }

        $value = $this->parseValue();

        $this->assertOperatorValueCompatibility($operator, $value, $operatorToken);

        return new ComparisonNode($field, $operator, $value);
    }

    protected function parseField(): string
    {
        $token = $this->consume(\Kevintherm\Exprc\Lexer::T_IDENTIFIER, 'Expected field identifier.');

        return (string) $token['value'];
    }

    /**
     * @return string|int|float|bool|null|array<int, mixed>|Node
     */
    private function parseValue(): string|int|float|bool|null|array|Node
    {
        if ($this->match(\Kevintherm\Exprc\Lexer::T_VALUE)) {
            return $this->previous()['value'];
        }

        if ($this->match(\Kevintherm\Exprc\Lexer::T_IDENTIFIER)) {
            return new IdentifierNode((string) $this->previous()['value']);
        }

        if ($this->check(\Kevintherm\Exprc\Lexer::T_LBRACKET) || $this->check(\Kevintherm\Exprc\Lexer::T_LPAREN)) {
            return $this->parseArrayLiteral();
        }

        throw $this->syntaxError($this->current(), 'Expected comparison value.');
    }

    /**
     * @return array<int, mixed>
     */
    private function parseArrayLiteral(): array
    {
        $endToken = null;

        if ($this->match(\Kevintherm\Exprc\Lexer::T_LBRACKET)) {
            $endToken = \Kevintherm\Exprc\Lexer::T_RBRACKET;
        } elseif ($this->match(\Kevintherm\Exprc\Lexer::T_LPAREN)) {
            $endToken = \Kevintherm\Exprc\Lexer::T_RPAREN;
        }

        if ($endToken === null) {
            throw $this->syntaxError($this->current(), 'Expected array literal start.');
        }

        $values = [];

        if (!$this->check($endToken)) {
            do {
                $values[] = $this->parseValue();
            } while ($this->match(\Kevintherm\Exprc\Lexer::T_COMMA));
        }

        $expectedLabel = $endToken === \Kevintherm\Exprc\Lexer::T_RBRACKET ? ']' : ')';
        $this->consume($endToken, sprintf('Expected %s to close array literal.', $expectedLabel));

        return $values;
    }

    /**
     * @param string|int|float|bool|null|array<int, mixed>|Node $value
     * @param array{type: string, value: mixed, position: int} $token
     */
    protected function assertOperatorValueCompatibility(string $operator, string|int|float|bool|null|array|Node $value, array $token): void
    {
        $supportedOperators = [
            '=', '!=', '>', '>=', '<', '<=',
            'LIKE', 'NOT LIKE',
            'IN', 'NOT IN',
            'CONTAINS', 'NOT CONTAINS',
            'IS NULL', 'IS NOT NULL',
        ];

        if (!in_array($operator, $supportedOperators, true)) {
            throw $this->syntaxError($token, sprintf('Unsupported operator "%s".', $operator));
        }

        if (in_array($operator, ['IN', 'NOT IN'], true) && !is_array($value)) {
            throw $this->syntaxError($token, sprintf('Operator %s requires an array value.', $operator));
        }

        if (
            in_array($operator, ['=', '!=', '>', '>=', '<', '<=', 'LIKE', 'NOT LIKE'], true)
            && is_array($value)
        ) {
            throw $this->syntaxError($token, sprintf('Operator %s does not accept an array value.', $operator));
        }

        if (in_array($operator, ['LIKE', 'NOT LIKE'], true) && !is_string($value) && !$value instanceof IdentifierNode) {
            throw $this->syntaxError($token, sprintf('Operator %s requires a string value.', $operator));
        }
    }

    /**
     * @param array{type: string, value: mixed, position: int} $token
     */
    private function syntaxError(array $token, string $message): ParserException
    {
        return new ParserException(sprintf('%s At position %d.', $message, (int) $token['position']));
    }

    /**
     * @return array{type: string, value: mixed, position: int}
     */
    private function current(): array
    {
        return $this->tokens[$this->cursor] ?? end($this->tokens);
    }

    /**
     * @return array{type: string, value: mixed, position: int}
     */
    private function previous(): array
    {
        return $this->tokens[$this->cursor - 1];
    }

    private function check(string $type): bool
    {
        $token = $this->current();

        return $token['type'] === $type;
    }

    private function match(string $type): bool
    {
        if (!$this->check($type)) {
            return false;
        }

        $this->cursor++;
        return true;
    }

    /**
     * @return array{type: string, value: mixed, position: int}
     */
    private function consume(string $type, string $message): array
    {
        if ($this->check($type)) {
            $this->cursor++;
            return $this->previous();
        }

        throw $this->syntaxError($this->current(), $message);
    }
}
