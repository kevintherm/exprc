<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Ast;

readonly class IdentifierNode implements Node
{
    public function __construct(
        public string $name
    ) {
    }

    public function accept(VisitorInterface $visitor): mixed
    {
        return $visitor->visitIdentifierNode($this);
    }
}
