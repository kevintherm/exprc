<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Tests\Unit;

use Kevintherm\Exprc\Ast\ComparisonNode;
use Kevintherm\Exprc\Ast\LogicalNode;
use Kevintherm\Exprc\Ast\NotNode;
use Kevintherm\Exprc\Parser;
use PHPUnit\Framework\TestCase;

final class ParserTest extends TestCase
{
    private Parser $parser;

    protected function setUp(): void
    {
        $this->parser = new Parser();
    }

    public function test_it_parses_simple_expression(): void
    {
        $ast = $this->parser->parse("status = 'active'");
        
        $this->assertInstanceOf(ComparisonNode::class, $ast);
        $this->assertEquals('status', $ast->field);
        $this->assertEquals('=', $ast->operator);
        $this->assertEquals('active', $ast->value);
    }

    public function test_it_parses_nested_logical_operators_with_precedence(): void
    {
        // Grammar: OR > AND > NOT > comparison
        // Should parse as: `a=1 OR (b=2 AND c=3)`
        $ast = $this->parser->parse("a = 1 OR b = 2 AND c = 3");
        
        $this->assertInstanceOf(LogicalNode::class, $ast);
        $this->assertEquals('OR', $ast->operator);
        $this->assertEquals('a', ($ast->left)->field);

        $this->assertInstanceOf(LogicalNode::class, $ast->right);
        $this->assertEquals('AND', ($ast->right)->operator);
        $this->assertEquals('b', ($ast->right->left)->field);
        $this->assertEquals('c', ($ast->right->right)->field);
    }

    public function test_it_parses_not_expressions(): void
    {
        $ast = $this->parser->parse("NOT a = 1");
        
        $this->assertInstanceOf(NotNode::class, $ast);
        $this->assertInstanceOf(ComparisonNode::class, $ast->node);
        $this->assertEquals('a', ($ast->node)->field);
    }

    public function test_it_parses_array_literals_in_membership(): void
    {
        $ast = $this->parser->parse("tags IN [1, 'two', true]");
        
        $this->assertInstanceOf(ComparisonNode::class, $ast);
        $this->assertEquals('IN', $ast->operator);
        $this->assertEquals([1, 'two', true], $ast->value);
    }

    public function test_it_validates_in_operator_requires_array(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Operator IN requires an array value');
        
        $this->parser->parse("status IN 'active'");
    }

    public function test_it_normalizes_case_of_operators(): void
    {
        $ast = $this->parser->parse("status like '%foo%'");
        
        $this->assertInstanceOf(ComparisonNode::class, $ast);
        $this->assertEquals('LIKE', $ast->operator);
    }

    public function test_it_fails_on_unsupported_operators(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unexpected character "@"');
        
        $this->parser->parse("status @ 'foo'");
    }
}
