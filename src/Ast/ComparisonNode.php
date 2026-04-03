<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Ast;

final class ComparisonNode implements Node
{
    /**
     * @param string|int|float|bool|null|array<int, mixed>|Node $value
     */
    public function __construct(
        public string $field,
        public string $operator,
        public string|int|float|bool|null|array|Node $value,
    ) {
    }
}
