# Exprc

Exprc is a tiny, decoupled rule engine for PHP

It parses rule strings into an AST once, then lets you evaluate that AST with different backends:

- in-memory records
- Laravel query builders
- custom callback handlers

## Prerequisites

- PHP 8.1+

## Install

```bash
composer require kevintherm/exprc
```

For Laravel QueryBuilder support:

```bash
composer require illuminate/database
```

## Architecture

Rule string -> Lexer -> Parser -> AST -> Evaluator

Core parser and AST are framework-agnostic. Evaluators are swappable adapters.

## Supported Operators

- `=` / `!=`
- `>` / `>=` / `<` / `<=`
- `LIKE` / `NOT LIKE`
- `IN` / `NOT IN`
- `CONTAINS` / `NOT CONTAINS`

## Logical Operators & Precedence

Exprc uses SQL-style keywords for logical operations. Symbols like `&&` or `||` are **not supported**.

- `NOT`: Inverts the following expression (Highest precedence)
- `AND`: Matches only if both sides are true
- `OR`: Matches if either side is true (Lowest precedence)

Use parentheses `( )` to group expressions and override default precedence:
`status = 'active' AND (priority = 'high' OR is_urgent = true)`

## Comparison Values

- **Literals**: `'strings'`, `"strings"`, `42`, `10.5`, `true`, `false`, `null`
- **Identifiers**: Unquoted words on the right side are treated as field paths (e.g., `verified = original_verified`)
- **Arrays**: `['a', 'b']` or `(1, 2, 3)`


```php
<?php

use Kevintherm\Exprc\Exprc;

$exprc = new Exprc();

$rule = "user.status = 'active' AND score >= 42";
$record = [
    'user' => ['status' => 'active'],
    'score' => 100,
];

$matches = $exprc->matches($rule, $record);
// true
```

## Parse Once, Evaluate Many

```php
<?php

use Kevintherm\Exprc\Exprc;
use Kevintherm\Exprc\Evaluators\InMemoryEpvaluator;
use Kevintherm\Exprc\Evaluators\CallbackEvaluator;

$exprc = new Exprc();
$ast = $exprc->parse("status IN ['active','pending'] AND tags CONTAINS 'beta'");

$inMemory = InMemoryEvaluator::for([
    'status' => 'active',
    'tags' => ['beta', 'pro'],
])->evaluate($ast);

$callback = CallbackEvaluator::for(function ($comparison): bool {
    return $comparison->field === 'status' && $comparison->value === 'active';
})->evaluate($ast);
```

## Query Builder Usage (Laravel)

Exprc uses Laravel query methods for JSON paths and containment. No raw SQL is generated.

```php
<?php

use Kevintherm\Exprc\Exprc;
use Kevintherm\Exprc\Resolvers\CollectionFieldResolver;

$exprc = new Exprc();
$ast = $exprc->parse("metadata['version'] = 'v2' AND tags CONTAINS 'beta'");

$resolver = new CollectionFieldResolver(
    tableAlias: 'r',
    fieldMap: [
        'status' => 'state',
    ],
);

$query = DB::table('rules as r');
QueryBuilderEvaluator::for($query, $resolver)->evaluate($ast);

$results = $query->get();
```

## Field Access

Supported syntax for parser and in-memory backend:

- dot notation: `user.profile.name`
- bracket notation: `tags[0]`, `metadata['key']`
- wildcard notation: `items[*]`

## Array Literals

Use either brackets or parentheses:

- `['active', 'pending']`
- `('active', 'pending')`
- `[1, 'two', true, null]`
- `[]` or `()`

## Extension Points

### Custom Evaluator

Implement `Kevintherm\Exprc\EvaluatorInterface`.

```php
public function evaluate(Node $node): mixed;
```

### Custom Field Resolver

Implement `Kevintherm\Exprc\Resolvers\FieldResolverInterface`.

```php
public function resolve(string $field): string;
```

## Notes

- AST nodes are readonly value objects with no behavior.
- Parser only builds AST and never evaluates.
- Evaluators fail fast with runtime exceptions on unknown nodes/operators.
