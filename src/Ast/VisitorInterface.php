<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Ast;

interface VisitorInterface
{
    public function visitComparisonNode(ComparisonNode $node): mixed;
    public function visitNullComparisonNode(NullComparisonNode $node): mixed;
    public function visitLogicalNode(LogicalNode $node): mixed;
    public function visitNotNode(NotNode $node): mixed;
    public function visitIdentifierNode(IdentifierNode $node): mixed;
}
