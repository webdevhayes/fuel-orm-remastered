<?php

use Orm\Observer_Typing;
use Orm\InvalidContentType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TypingBoundaryCoverageTest extends TestCase
{
    public static function conversions(): array
    {
        return [
            'tinyint' => ['tinyint', '127', 'before', 127],
            'smallint' => ['smallint', '-32768', 'after', -32768],
            'mediumint' => ['mediumint', '8388607', 'after', 8388607],
            'bigint' => ['bigint', '2147483648', 'after', 2147483648],
            'integer' => ['integer', '0042', 'before', 42],
            'negative integer' => ['int', '-42', 'before', -42],
            'zero integer' => ['int', '0', 'after', 0],
            'integer boolean' => ['int', true, 'before', 1],
            'double' => ['double', '1.25', 'after', 1.25],
            'decimal' => ['decimal', '-2.5', 'after', -2.5],
            'float zero' => ['float', '0', 'after', 0.0],
            'tinytext' => ['tinytext', 12, 'before', '12'],
            'mediumtext' => ['mediumtext', false, 'before', ''],
            'longtext' => ['longtext', true, 'before', '1'],
            'varchar' => ['varchar', 0, 'before', '0'],
            'text after' => ['text', 12, 'after', 12],
            'varchar after' => ['varchar', 12, 'after', 12],
            'boolean true' => ['boolean', true, 'before', 1],
            'boolean false' => ['boolean', false, 'before', 0],
            'bool zero string' => ['bool', '0', 'before', 0],
            'bool one string' => ['bool', '1', 'after', true],
            'bool zero integer' => ['bool', 0, 'after', false],
            'bool two integer' => ['bool', 2, 'after', false],
            'unknown type' => ['custom_type', '0042', 'before', '0042'],
            'unknown after' => ['custom_type', false, 'after', false],
            'no type' => ['', '0042', 'before', '0042'],
            'null before' => ['int', null, 'before', null],
            'null after' => ['bool', null, 'after', null],
            'set after' => ['set', 'red,blue', 'after', ['red', 'blue']],
            'json scalar' => ['json', '42', 'after', 42],
        ];
    }

    #[DataProvider('conversions')]
    public function testTypeConversion(string $type, mixed $input, string $event, mixed $expected): void
    {
        self::assertSame($expected, Observer_Typing::typecast('value', $input, ['data_type' => $type], $event));
    }

    public static function constraints(): array
    {
        return [
            'minimum' => ['int', -5, ['min' => -5], -5],
            'maximum' => ['int', 5, ['max' => 5], 5],
            'default zero' => ['int', null, ['null' => false, 'default' => '0'], 0],
            'default false' => ['bool', null, ['null' => false, 'default' => false], 0],
            'default text' => ['text', null, ['null' => false, 'default' => 'pending'], 'pending'],
            'varchar exact length' => ['varchar', 'abc', ['character_maximum_length' => 3], 'abc'],
            'varchar truncation' => ['varchar', 'abcdef', ['character_maximum_length' => 3], 'abc'],
            'varchar unlimited' => ['varchar', 'abcdef', ['character_maximum_length' => 0], 'abcdef'],
            'enum allowed' => ['enum', 'active', ['options' => ['active', 'inactive']], 'active'],
            'set allowed' => ['set', ['red', 'blue'], ['options' => ['red', 'blue']], 'red,blue'],
        ];
    }

    #[DataProvider('constraints')]
    public function testValidConstraints(string $type, mixed $input, array $settings, mixed $expected): void
    {
        self::assertSame($expected, Observer_Typing::typecast('value', $input, ['data_type' => $type] + $settings));
    }

    public static function invalidValues(): array
    {
        return [
            'required null' => ['int', null, ['null' => false]],
            'below minimum' => ['int', -6, ['min' => -5]],
            'above maximum' => ['int', 6, ['max' => 5]],
            'integer array' => ['int', [], []],
            'integer object' => ['int', new \stdClass(), []],
            'varchar array' => ['varchar', [], []],
            'varchar object' => ['varchar', new \stdClass(), []],
            'float array' => ['float', [], []],
            'enum multiple' => ['enum', 'a,b', ['options' => ['a', 'b']]],
            'set unknown' => ['set', 'c', ['options' => ['a', 'b']]],
        ];
    }

    #[DataProvider('invalidValues')]
    public function testInvalidConstraints(string $type, mixed $input, array $settings): void
    {
        $this->expectException(InvalidContentType::class);
        Observer_Typing::typecast('value', $input, ['data_type' => $type] + $settings);
    }
}
