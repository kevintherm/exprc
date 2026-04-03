<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Ast;

final class IdentifierNode implements Node
{
    public function __construct(
        public string $name
    ) {
    }
}
