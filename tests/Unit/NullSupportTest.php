<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Tests\Unit;

use Kevintherm\Exprc\Ast\NullComparisonNode;
use Kevintherm\Exprc\Parser;
use PHPUnit\Framework\TestCase;

final class NullSupportTest extends TestCase
{
    private Parser $parser;

    protected function setUp(): void
    {
        $this->parser = new Parser();
    }

    public function test_it_parses_is_null(): void
    {
        $node = $this->parser->parse('status IS NULL');
        $this->assertInstanceOf(NullComparisonNode::class, $node);
        $this->assertEquals('status', $node->field);
        $this->assertFalse($node->isNot);
    }

    public function test_it_parses_is_not_null(): void
    {
        $node = $this->parser->parse('status IS NOT NULL');
        $this->assertInstanceOf(NullComparisonNode::class, $node);
        $this->assertEquals('status', $node->field);
        $this->assertTrue($node->isNot);
    }

    public function test_it_evaluates_is_null_in_memory(): void
    {
        $evaluator = \Kevintherm\Exprc\Evaluators\InMemoryEvaluator::for(['status' => null, 'name' => 'John']);
        $this->assertTrue($evaluator->evaluate($this->parser->parse('status IS NULL')));
        $this->assertFalse($evaluator->evaluate($this->parser->parse('name IS NULL')));
    }

    public function test_it_evaluates_is_not_null_in_memory(): void
    {
        $evaluator = \Kevintherm\Exprc\Evaluators\InMemoryEvaluator::for(['status' => null, 'name' => 'John']);
        $this->assertFalse($evaluator->evaluate($this->parser->parse('status IS NOT NULL')));
        $this->assertTrue($evaluator->evaluate($this->parser->parse('name IS NOT NULL')));
    }
}
