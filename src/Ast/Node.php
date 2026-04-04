<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Ast;

interface Node
{
    public function accept(VisitorInterface $visitor): mixed;
}
