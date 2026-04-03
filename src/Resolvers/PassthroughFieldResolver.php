<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Resolvers;

final class PassthroughFieldResolver implements \Kevintherm\Exprc\Resolvers\FieldResolverInterface
{
    public function resolve(string $field): string
    {
        return $field;
    }
}
