<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Tests\Unit;

use Kevintherm\Exprc\Lexer;
use PHPUnit\Framework\TestCase;

final class LexerTest extends TestCase
{
    private Lexer $lexer;

    protected function setUp(): void
    {
        $this->lexer = new Lexer();
    }

    public function test_it_tokenizes_simple_comparison(): void
    {
        $tokens = $this->lexer->tokenize("status = 'active'");

        $this->assertCount(4, $tokens);
        $this->assertEquals(Lexer::T_IDENTIFIER, $tokens[0]['type']);
        $this->assertEquals('status', $tokens[0]['value']);
        $this->assertEquals(Lexer::T_OPERATOR, $tokens[1]['type']);
        $this->assertEquals('=', $tokens[1]['value']);
        $this->assertEquals(Lexer::T_VALUE, $tokens[2]['type']);
        $this->assertEquals('active', $tokens[2]['value']);
        $this->assertEquals(Lexer::T_EOF, $tokens[3]['type']);
    }

    public function test_it_handles_complex_identifiers(): void
    {
        $tokens = $this->lexer->tokenize("user.profile['meta_data'][0].id");

        $this->assertEquals(Lexer::T_IDENTIFIER, $tokens[0]['type']);
        $this->assertEquals("user.profile['meta_data'][0].id", $tokens[0]['value']);
    }

    public function test_it_tokenizes_logical_operators_and_grouping(): void
    {
        $tokens = $this->lexer->tokenize("(a = 1 OR b = 2) AND NOT c = 3");

        $types = array_map(fn($t) => $t['type'], $tokens);
        $expected = [
            Lexer::T_LPAREN,
            Lexer::T_IDENTIFIER, Lexer::T_OPERATOR, Lexer::T_VALUE,
            Lexer::T_OR,
            Lexer::T_IDENTIFIER, Lexer::T_OPERATOR, Lexer::T_VALUE,
            Lexer::T_RPAREN,
            Lexer::T_AND,
            Lexer::T_NOT,
            Lexer::T_IDENTIFIER, Lexer::T_OPERATOR, Lexer::T_VALUE,
            Lexer::T_EOF
        ];

        $this->assertEquals($expected, $types);
    }

    public function test_it_tokenizes_array_literals(): void
    {
        $tokens = $this->lexer->tokenize("tags IN ['a', 'b', 3]");

        $this->assertEquals(Lexer::T_LBRACKET, $tokens[2]['type']);
        $this->assertEquals(Lexer::T_VALUE, $tokens[3]['type']);
        $this->assertEquals('a', $tokens[3]['value']);
        $this->assertEquals(Lexer::T_COMMA, $tokens[4]['type']);
        $this->assertEquals(Lexer::T_VALUE, $tokens[5]['type']);
        $this->assertEquals('b', $tokens[5]['value']);
    }

    public function test_it_tokenizes_not_contains_as_single_operator(): void
    {
        $tokens = $this->lexer->tokenize("tags NOT CONTAINS 'beta'");

        $this->assertEquals(Lexer::T_OPERATOR, $tokens[1]['type']);
        $this->assertEquals('NOT CONTAINS', $tokens[1]['value']);
    }
}
