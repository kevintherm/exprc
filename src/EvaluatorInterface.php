<?php

declare(strict_types=1);

namespace Kevintherm\Exprc;

use Kevintherm\Exprc\Ast\Node;

interface EvaluatorInterface
{
    public function evaluate(Node $node): mixed;

    public function beforeProcessNode(Node $node): void;

    public function afterProcessNode(Node $node, mixed $result): void;
}
