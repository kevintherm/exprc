<?php

declare(strict_types=1);

namespace Kevintherm\Exprc\Tests\Unit;

use Kevintherm\Exprc\Evaluators\InMemoryEvaluator;
use Kevintherm\Exprc\Parser;
use PHPUnit\Framework\TestCase;

final class InMemoryEvaluatorTest extends TestCase
{
    private Parser $parser;

    protected function setUp(): void
    {
        $this->parser = new Parser();
    }

    private function evaluate(string $rule, array $record): bool
    {
        $ast = $this->parser->parse($rule);
        $evaluator = new InMemoryEvaluator($record);
        return (bool) $evaluator->evaluate($ast);
    }

    public function test_it_evaluates_simple_comparisons(): void
    {
        $this->assertTrue($this->evaluate("status = 'active'", ['status' => 'active']));
        $this->assertFalse($this->evaluate("status = 'active'", ['status' => 'pending']));
        $this->assertTrue($this->evaluate("score >= 42", ['score' => 45]));
        $this->assertFalse($this->evaluate("score < 42", ['score' => 45]));
    }

    public function test_it_evaluates_numeric_string_looseness(): void
    {
        $this->assertTrue($this->evaluate("score = '42'", ['score' => 42]));
        $this->assertTrue($this->evaluate("score = 42", ['score' => '42 ']));
    }

    public function test_it_evaluates_like_operator(): void
    {
        $this->assertTrue($this->evaluate("email LIKE '%@gmail.com'", ['email' => 'user@gmail.com']));
        $this->assertTrue($this->evaluate("email LIKE 'user%'", ['email' => 'USER@gmail.com'])); // Case-insensitive
        $this->assertFalse($this->evaluate("email LIKE '%@hotmail.com'", ['email' => 'user@gmail.com']));
    }

    public function test_it_evaluates_in_membership(): void
    {
        $this->assertTrue($this->evaluate("status IN ['active', 'pending']", ['status' => 'active']));
        $this->assertFalse($this->evaluate("status IN ['active', 'pending']", ['status' => 'done']));
    }

    public function test_it_evaluates_contains_for_arrays(): void
    {
        $record = ['tags' => ['beta', 'pro', 'vip']];

        $this->assertTrue($this->evaluate("tags CONTAINS 'beta'", $record));
        $this->assertTrue($this->evaluate("tags CONTAINS ['beta', 'vip']", $record));
        $this->assertFalse($this->evaluate("tags CONTAINS ['beta', 'missing']", $record));
    }

    public function test_it_evaluates_contains_for_strings(): void
    {
        $record = ['bio' => 'A fast developer'];

        $this->assertTrue($this->evaluate("bio CONTAINS 'fast'", $record));
        $this->assertFalse($this->evaluate("bio CONTAINS 'slow'", $record));
    }

    public function test_it_resolves_nested_paths(): void
    {
        $record = [
            'user' => [
                'profile' => ['status' => 'active'],
                'emails' => ['user1@example.com', 'user2@example.com']
            ]
        ];

        $this->assertTrue($this->evaluate("user.profile.status = 'active'", $record));
        $this->assertTrue($this->evaluate("user.emails CONTAINS 'user1@example.com'", $record));
    }

    public function test_it_handles_wildcard_resolution(): void
    {
        $record = [
            'items' => [
                ['id' => 1, 'active' => true],
                ['id' => 2, 'active' => false],
                ['id' => 3, 'active' => true],
            ]
        ];

        $this->assertTrue($this->evaluate("items[*].id = 2", $record));
        $this->assertTrue($this->evaluate("items[*].active = true", $record));
        $this->assertFalse($this->evaluate("items[*].id = 4", $record));
    }

    public function test_it_evaluates_not_and_logical_groups(): void
    {
        $record = ['status' => 'active', 'score' => 10];

        $this->assertTrue($this->evaluate("NOT status = 'pending'", $record));
        $this->assertTrue($this->evaluate("(status = 'active' OR status = 'pending') AND score < 20", $record));
        $this->assertFalse($this->evaluate("status = 'active' AND NOT score > 5", $record));
    }
}
