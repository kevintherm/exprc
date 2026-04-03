<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Ast;

final class LogicalNode implements Node
{
    public function __construct(
        public string $operator,
        public Node $left,
        public Node $right,
    ) {
    }
}
