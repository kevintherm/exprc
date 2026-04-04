<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Ast;

readonly class LogicalNode implements Node
{
    public function __construct(
        public string $operator,
        public Node $left,
        public Node $right,
    ) {
    }

    public function accept(VisitorInterface $visitor): mixed
    {
        return $visitor->visitLogicalNode($this);
    }
}
