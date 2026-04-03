<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Resolvers;

interface FieldResolverInterface
{
    public function resolve(string $field): string;
}
