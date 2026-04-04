<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Ast;

readonly class NullComparisonNode implements Node
{
    public function __construct(
        public string $field,
        public bool $isNot = false
    ) {
    }

    public function accept(VisitorInterface $visitor): mixed
    {
        return $visitor->visitNullComparisonNode($this);
    }
}
