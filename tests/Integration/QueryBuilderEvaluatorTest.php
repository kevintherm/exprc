<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Tests\Integration;

use Kevintherm\Exprc\Evaluators\QueryBuilderEvaluator;
use Kevintherm\Exprc\Parser;
use PHPUnit\Framework\TestCase;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Database\Connection;
use PHPUnit\Framework\MockObject\MockObject;

final class QueryBuilderEvaluatorTest extends TestCase
{
    private Parser $parser;

    protected function setUp(): void
    {
        $this->parser = new Parser();
    }

    /**
     * @return Builder|MockObject
     */
    private function createMockBuilder(): Builder
    {
        $grammar = $this->createMock(Grammar::class);
        $connection = $this->getMockBuilder(Connection::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getQueryGrammar'])
            ->getMock();
        $connection->method('getQueryGrammar')->willReturn($grammar);

        $builder = $this->getMockBuilder(Builder::class)
            ->setConstructorArgs([$connection, $grammar])
            ->onlyMethods(['where', 'orWhere', 'whereIn', 'orWhereIn', 'whereJsonContains', 'orWhereJsonContains'])
            ->getMock();

        return $builder;
    }

    public function test_it_applies_simple_where_to_builder(): void
    {
        $builder = $this->createMockBuilder();
        $builder->expects($this->once())
            ->method('where')
            ->with('status', '=', 'active');

        $ast = $this->parser->parse("status = 'active'");
        $evaluator = new QueryBuilderEvaluator($builder);
        $evaluator->evaluate($ast);
    }

    public function test_it_applies_nested_logical_nodes_as_closures(): void
    {
        $builder = $this->createMockBuilder();
        $builder->expects($this->once())
            ->method('where')
            ->with($this->isInstanceOf(\Closure::class));

        $ast = $this->parser->parse("a = 1 OR b = 2");
        $evaluator = new QueryBuilderEvaluator($builder);
        $evaluator->evaluate($ast);
    }

    public function test_it_applies_json_paths_from_bracket_notation(): void
    {
        $builder = $this->createMockBuilder();
        $builder->expects($this->once())
            ->method('where')
            ->with('meta->version', '=', 'v1');

        $ast = $this->parser->parse("meta['version'] = 'v1'");
        $evaluator = new QueryBuilderEvaluator($builder);
        $evaluator->evaluate($ast);
    }

    public function test_it_applies_where_in_for_membership(): void
    {
        $builder = $this->createMockBuilder();
        $builder->expects($this->once())
            ->method('whereIn')
            ->with('status', ['active', 'pending']);

        $ast = $this->parser->parse("status IN ['active', 'pending']");
        $evaluator = new QueryBuilderEvaluator($builder);
        $evaluator->evaluate($ast);
    }

    public function test_it_applies_where_json_contains_for_contains(): void
    {
        $builder = $this->createMockBuilder();
        $builder->expects($this->once())
            ->method('whereJsonContains')
            ->with('tags', 'beta');

        $ast = $this->parser->parse("tags CONTAINS 'beta'");
        $evaluator = new QueryBuilderEvaluator($builder);
        $evaluator->evaluate($ast);
    }

    public function test_it_inverts_query_logic_for_not_expressions(): void
    {
        $builder = $this->createMockBuilder();
        $builder->expects($this->once())
            ->method('where')
            ->with('status', '!=', 'active');

        $ast = $this->parser->parse("NOT status = 'active'");
        $evaluator = new QueryBuilderEvaluator($builder);
        $evaluator->evaluate($ast);
    }
}
