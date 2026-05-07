<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Evaluators;

use Kevintherm\Exprc\Ast\ComparisonNode;
use Kevintherm\Exprc\Ast\LogicalNode;
use Kevintherm\Exprc\Ast\Node;
use Kevintherm\Exprc\Ast\NotNode;
use Kevintherm\Exprc\EvaluatorInterface;
use Kevintherm\Exprc\Resolvers\CollectionFieldResolver;
use Kevintherm\Exprc\Resolvers\FieldResolverInterface;
use RuntimeException;

class QueryBuilderEvaluator implements EvaluatorInterface
{
    /**
     * @param object $query Illuminate query builder instance
     */
    public function __construct(
        protected readonly object $query,
        ?FieldResolverInterface $resolver = null,
    ) {
        $this->resolver = $resolver ?? new CollectionFieldResolver();
    }

    protected readonly FieldResolverInterface $resolver;

    /**
     * Fluent factory that returns an evaluator configured with a query builder.
     */
    public static function for(object $query, ?FieldResolverInterface $resolver = null): self
    {
        return new self($query, $resolver);
    }

    /**
     * Backward-compatible one-shot API.
     */
    public static function apply(object $query, Node $ast, ?FieldResolverInterface $resolver = null): object
    {
        return self::for($query, $resolver)->evaluate($ast);
    }

    public function evaluate(Node $node): mixed
    {
        $this->beforeProcessNode($node);
        $this->applyNode($this->query, $node, 'and');
        $this->afterProcessNode($node, $this->query);

        return $this->query;
    }

    public function beforeProcessNode(Node $node): void
    {
    }

    public function afterProcessNode(Node $node, mixed $result): void
    {
    }

    protected function applyNode(object $builder, Node $node, string $boolean): void
    {
        if ($node instanceof LogicalNode) {
            $this->applyLogicalNode($builder, $node, $boolean);
            return;
        }

        if ($node instanceof NotNode) {
            $this->applyNode($builder, $this->negateNode($node->node), $boolean);
            return;
        }

        if ($node instanceof ComparisonNode) {
            $this->applyComparisonNode($builder, $node, $boolean);
            return;
        }

        if ($node instanceof \Kevintherm\Exprc\Ast\NullComparisonNode) {
            $this->applyNullComparisonNode($builder, $node, $boolean);
            return;
        }

        throw new RuntimeException('Unknown AST node received by QueryBuilderEvaluator.');
    }

    protected function applyNullComparisonNode(object $builder, \Kevintherm\Exprc\Ast\NullComparisonNode $node, string $boolean): void
    {
        $field = $this->resolver->resolve($node->field);
        
        if ($node->isNot) {
            /** @phpstan-ignore-next-line */
            $builder->whereNotNull($field, $boolean);
        } else {
            /** @phpstan-ignore-next-line */
            $builder->whereNull($field, $boolean);
        }
    }

    protected function applyLogicalNode(object $builder, LogicalNode $node, string $boolean): void
    {
        $operator = strtoupper($node->operator);

        if ($operator === 'AND') {
            $this->applyNestedWhere($builder, $boolean, function (object $nested) use ($node): void {
                $this->applyNode($nested, $node->left, 'and');
                $this->applyNode($nested, $node->right, 'and');
            });

            return;
        }

        if ($operator === 'OR') {
            $this->applyNestedWhere($builder, $boolean, function (object $nested) use ($node): void {
                $this->applyNode($nested, $node->left, 'and');
                $this->applyNode($nested, $node->right, 'or');
            });

            return;
        }

        throw new RuntimeException(sprintf('Unsupported logical operator "%s".', $node->operator));
    }

    protected function applyComparisonNode(object $builder, ComparisonNode $node, string $boolean): void
    {
        $field = $this->resolver->resolve($node->field);
        $operator = strtoupper($node->operator);

        if ($operator === 'IN' || $operator === 'NOT IN') {
            if (!is_array($node->value)) {
                throw new RuntimeException(sprintf('Operator %s requires an array value.', $operator));
            }

            $this->applyInClause($builder, $field, $node->value, $boolean, $operator === 'NOT IN');
            return;
        }

        if ($operator === 'CONTAINS' || $operator === 'NOT CONTAINS') {
            $this->applyContainsClause($builder, $field, $node->value, $boolean, $operator === 'NOT CONTAINS');
            return;
        }

        $sqlOperator = $this->toSqlOperator($operator);
        $method = $boolean === 'or' ? 'orWhere' : 'where';

        $builder->{$method}($field, $sqlOperator, $node->value);
    }

    /**
     * @param callable(object): void $callback
     */
    protected function applyNestedWhere(object $builder, string $boolean, callable $callback): void
    {
        $method = $boolean === 'or' ? 'orWhere' : 'where';
        $builder->{$method}(function ($nested) use ($callback): void {
            $callback($nested);
        });
    }

    /**
     * @param array<int, mixed> $values
     */
    protected function applyInClause(object $builder, string $field, array $values, string $boolean, bool $not): void
    {
        if ($not) {
            $method = $boolean === 'or' ? 'orWhereNotIn' : 'whereNotIn';
            $builder->{$method}($field, $values);
            return;
        }

        $method = $boolean === 'or' ? 'orWhereIn' : 'whereIn';
        $builder->{$method}($field, $values);
    }

    /**
     * @param string|int|float|bool|null|array<int, mixed> $value
     */
    private function applyContainsClause(object $builder, string $field, string|int|float|bool|null|array $value, string $boolean, bool $not): void
    {
        if (is_array($value)) {
            if ($value === []) {
                return;
            }

            $this->applyNestedWhere($builder, $boolean, function (object $nested) use ($field, $value, $not): void {
                foreach ($value as $index => $item) {
                    $itemBoolean = $not && $index > 0 ? 'or' : 'and';
                    $this->applyContainsClause($nested, $field, $item, $itemBoolean, $not);
                }
            });

            return;
        }

        if ($not) {
            $this->applyJsonDoesntContain($builder, $field, $value, $boolean);
            return;
        }

        $method = $boolean === 'or' ? 'orWhereJsonContains' : 'whereJsonContains';
        if (!method_exists($builder, $method)) {
            throw new RuntimeException(sprintf('Builder does not support %s.', $method));
        }

        $builder->{$method}($field, $value);
    }

    private function applyJsonDoesntContain(object $builder, string $field, string|int|float|bool|null $value, string $boolean): void
    {
        $method = $boolean === 'or' ? 'orWhereJsonDoesntContain' : 'whereJsonDoesntContain';
        if (method_exists($builder, $method)) {
            $builder->{$method}($field, $value);
            return;
        }

        if (!method_exists($builder, 'whereJsonContains')) {
            throw new RuntimeException('Builder does not support JSON contains methods.');
        }

        if ($boolean === 'or') {
            $builder->orWhere(function ($nested) use ($field, $value): void {
                $nested->whereJsonContains($field, $value, 'and', true);
            });
            return;
        }

        $builder->whereJsonContains($field, $value, 'and', true);
    }

    protected function toSqlOperator(string $operator): string
    {
        return match ($operator) {
            '=', '!=', '>', '>=', '<', '<=', 'LIKE', 'NOT LIKE' => $operator,
            default => throw new RuntimeException(sprintf('Unsupported operator "%s" for query builder.', $operator)),
        };
    }

    protected function negateNode(Node $node): Node
    {
        if ($node instanceof NotNode) {
            return $node->node;
        }

        if ($node instanceof LogicalNode) {
            if (strtoupper($node->operator) === 'AND') {
                return new LogicalNode('OR', $this->negateNode($node->left), $this->negateNode($node->right));
            }

            return new LogicalNode('AND', $this->negateNode($node->left), $this->negateNode($node->right));
        }

        if ($node instanceof ComparisonNode) {
            return new ComparisonNode($node->field, $this->invertOperator($node->operator), $node->value);
        }

        throw new RuntimeException('Unknown AST node received while negating query expression.');
    }

    protected function invertOperator(string $operator): string
    {
        return match (strtoupper($operator)) {
            '=' => '!=',
            '!=' => '=',
            '>' => '<=',
            '>=' => '<',
            '<' => '>=',
            '<=' => '>',
            'LIKE' => 'NOT LIKE',
            'NOT LIKE' => 'LIKE',
            'IN' => 'NOT IN',
            'NOT IN' => 'IN',
            'CONTAINS' => 'NOT CONTAINS',
            'NOT CONTAINS' => 'CONTAINS',
            default => throw new RuntimeException(sprintf('Unsupported operator "%s" for negation.', $operator)),
        };
    }
}
