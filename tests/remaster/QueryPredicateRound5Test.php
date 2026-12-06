<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class QueryPredicateRound5Test extends TestCase
{
    public static function predicates(): array
    {
        $cases = [];
        foreach (['where', 'having'] as $clause) {
            foreach (['id', 'status', 't1.id', 't0.total', 'other.name'] as $field) {
                foreach ([['=', 0], ['!=', null], ['>', 10], ['IN', [1, 2]], ['LIKE', 'a%']] as [$operator, $value]) {
                    $cases[] = [$clause, $field, $operator, $value];
                }
            }
        }
        return $cases;
    }

    #[DataProvider('predicates')]
    public function testPredicateNormalization(string $clause, string $field, string $operator, mixed $value): void
    {
        $query = \Orm\Query::forge('Round5UnusedModel', null);
        $method = '_'.$clause;
        $type = 'and_'.$clause;
        $expected = str_contains($field, '.') ? $field : 't0.'.$field;
        self::assertSame($query, $query->$method([$field, $operator, $value], $type));
        $property = new ReflectionProperty($query, $clause);
        self::assertSame([[$type, [$expected, $operator, $value]]], $property->getValue($query));
        self::assertSame($query, $query->$method([$field, $value], 'or_'.$clause));
        self::assertSame([
            [$type, [$expected, $operator, $value]],
            ['or_'.$clause, [$expected, '=', $value]],
        ], $property->getValue($query));
    }
}
