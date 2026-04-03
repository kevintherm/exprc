<?php

declare(strict_types=1);

namespace Kevintherm\Exprc;

use Kevintherm\Exprc\Ast\Node;
use Kevintherm\Exprc\Evaluators\CallbackEvaluator;
use Kevintherm\Exprc\Evaluators\InMemoryEvaluator;
use Kevintherm\Exprc\Evaluators\QueryBuilderEvaluator;
use Kevintherm\Exprc\Exceptions\ExprcException;
use Kevintherm\Exprc\Resolvers\FieldResolverInterface;

/**
 * The main entry point for the Exprkit rule engine.
 *
 * This facade provides a simplified API for parsing rule strings into an AST
 * and evaluating that AST against different backends (in-memory, query builders, etc.).
 */
final class Exprc
{
    /**
     * @param Parser|null $parser The parser instance to use. If null, a new instance will be created.
     */
    public function __construct(private readonly ?Parser $parser = null)
    {
    }

    /**
     * Parse a rule string into an Abstract Syntax Tree (AST) node.
     *
     * @param string $rule The rule string to parse (e.g., "status = 'active' AND score > 10").
     * @return Node The root node of the generated AST.
     * @throws \Kevintherm\Exprc\Exceptions\ExprcException If a syntax or tokenization error occurs.
     */
    public function parse(string $rule): Node
    {
        try {
            $parser = $this->parser ?? new Parser();

            return $parser->parse($rule);
        } catch (\Throwable $e) {
            throw $this->wrapException($e);
        }
    }

    /**
     * Check a rule against a single in-memory record (array or object).
     *
     * @param Node $ast The AST node to evaluate.
     * @param array<string|int, mixed> $record The data record to evaluate against.
     * @return bool True if the record matches the rule, false otherwise.
     * @throws \Kevintherm\Exprc\Exceptions\ExprcException If an evaluation error occurs.
     */
    public function evaluateInMemory(Node $ast, array $record): bool
    {
        try {
            return (bool) (new InMemoryEvaluator($record))->evaluate($ast);
        } catch (\Throwable $e) {
            throw $this->wrapException($e);
        }
    }

    /**
     * Apply an AST to a Laravel Query Builder instance.
     *
     * This method mutates the provided query builder by adding appropriate WHERE clauses.
     *
     * @param Node $ast The AST node to apply.
     * @param object $query An instance of Illuminate\Database\Query\Builder or Illuminate\Database\Eloquent\Builder.
     * @param FieldResolverInterface|null $resolver Optional resolver to map logical fields to database columns/JSON paths.
     * @return object The mutated query builder instance.
     * @throws \Kevintherm\Exprc\Exceptions\ExprcException If an error occurs while applying the query.
     */
    public function applyToQuery(Node $ast, object $query, ?FieldResolverInterface $resolver = null): object
    {
        try {
            return (new QueryBuilderEvaluator($query, $resolver))->evaluate($ast);
        } catch (\Throwable $e) {
            throw $this->wrapException($e);
        }
    }

    /**
     * Evaluate an AST using a custom callback for each comparison node.
     *
     * @param Node $ast The AST node to evaluate.
     * @param callable(\Kevintherm\Exprc\Ast\ComparisonNode): bool $handler A callback that receives a ComparisonNode and returns a boolean.
     * @return bool The overall boolean result of the evaluation.
     * @throws \Kevintherm\Exprc\Exceptions\ExprcException If an error occurs during evaluation.
     */
    public function evaluateWithCallback(Node $ast, callable $handler): bool
    {
        try {
            return (bool) (new CallbackEvaluator($handler))->evaluate($ast);
        } catch (\Throwable $e) {
            throw $this->wrapException($e);
        }
    }

    /**
     * A convenience method to parse and evaluate a rule against a record in one call.
     *
     * @param string $rule The rule string to evaluate.
     * @param array<string|int, mixed> $record The data record to evaluate against.
     * @return bool True if the record matches the rule, false otherwise.
     * @throws \Kevintherm\Exprc\Exceptions\ExprcException If a syntax or evaluation error occurs.
     */
    public function matches(string $rule, array $record): bool
    {
        return $this->evaluateInMemory($this->parse($rule), $record);
    }

    /**
     * Ensure any thrown exception is an instance of ExprcException.
     *
     * @param \Throwable $e The exception to wrap.
     * @return \Throwable The wrapped or original exception.
     */
    private function wrapException(\Throwable $e): \Throwable
    {
        if ($e instanceof ExprcException) {
            return $e;
        }

        return new ExprcException($e->getMessage(), (int) $e->getCode(), $e);
    }
}
