<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Ast;

readonly class NotNode implements Node
{
    public function __construct(public Node $node)
    {
    }

    public function accept(VisitorInterface $visitor): mixed
    {
        return $visitor->visitNotNode($this);
    }
}
