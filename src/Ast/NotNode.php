<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Ast;

final class NotNode implements Node
{
    public function __construct(public Node $node)
    {
    }
}
