<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Evaluators;

use Closure;
use Kevintherm\Exprc\Ast\ComparisonNode;
use Kevintherm\Exprc\Ast\LogicalNode;
use Kevintherm\Exprc\Ast\Node;
use Kevintherm\Exprc\Ast\NotNode;
use Kevintherm\Exprc\EvaluatorInterface;
use RuntimeException;

class CallbackEvaluator implements EvaluatorInterface
{
    protected readonly Closure $handler;

    /**
     * @param callable(ComparisonNode): bool $handler
     */
    public function __construct(callable $handler)
    {
        $this->handler = $handler instanceof Closure
            ? $handler
            : Closure::fromCallable($handler);
    }

    /**
     * Fluent factory that returns an evaluator configured with a callback.
     *
     * @param callable(ComparisonNode): bool $handler
     */
    public static function for(callable $handler): self
    {
        return new self($handler);
    }

    /**
     * Backward-compatible one-shot API.
     *
     * @param callable(ComparisonNode): bool $handler
     */
    public static function match(callable $handler, Node $ast): mixed
    {
        return self::for($handler)->evaluate($ast);
    }

    public function evaluate(Node $node): mixed
    {
        $this->beforeProcessNode($node);
        $result = $this->evaluateNode($node);
        $this->afterProcessNode($node, $result);

        return $result;
    }

    public function beforeProcessNode(Node $node): void
    {
    }

    public function afterProcessNode(Node $node, mixed $result): void
    {
    }

    private function evaluateNode(Node $node): bool
    {
        if ($node instanceof ComparisonNode || $node instanceof \Kevintherm\Exprc\Ast\NullComparisonNode) {
            /** @phpstan-ignore-next-line */
            return (bool) ($this->handler)($node);
        }

        if ($node instanceof LogicalNode) {
            $left = $this->evaluateNode($node->left);
            $right = $this->evaluateNode($node->right);

            return strtoupper($node->operator) === 'AND'
                ? ($left && $right)
                : ($left || $right);
        }

        if ($node instanceof NotNode) {
            return !$this->evaluateNode($node->node);
        }

        throw new RuntimeException('Unknown AST node received by CallbackEvaluator.');
    }
}
