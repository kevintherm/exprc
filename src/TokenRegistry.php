<?php

declare(strict_types=1);

namespace Kevintherm\Exprc;

class TokenRegistry
{
    /** @var array<string, string> */
    private array $tokens = [];

    public function __construct()
    {
        $this->registerDefaultTokens();
    }

    public function register(string $name, string $pattern): void
    {
        $this->tokens[$name] = $pattern;
    }

    public function getTokens(): array
    {
        return $this->tokens;
    }

    private function registerDefaultTokens(): void
    {
        // Symbols
        $this->register('LEFT_PAREN', '\(');
        $this->register('RIGHT_PAREN', '\)');
        $this->register('LEFT_BRACKET', '\[');
        $this->register('RIGHT_BRACKET', '\]');
        $this->register('DOT', '\.');
        $this->register('COMMA', ',');
        $this->register('ASTERISK', '\*');
        
        // Operators
        $this->register('OPERATOR', '!=|>=|<=|>|<|=');
        
        // Keywords (will be handled by Lexer specifically if needed as VALUE or IDENTIFIER)
        // These are more like "Reserved Words" patterns
    }
}
