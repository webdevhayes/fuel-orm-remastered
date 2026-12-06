<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Orm\Observer_Typing as Typing;
final class TypingScalarCoverageTest extends TestCase {
 public function testScalarConversions(): void {
  self::assertSame('42',Typing::type_string(42,[]));
  self::assertSame('abc',Typing::type_string('abcdef',['character_maximum_length'=>3]));
  self::assertSame(5,Typing::type_integer('5',['min'=>5,'max'=>5]));
  self::assertSame(2.5,Typing::type_float_after('2.5'));
  self::assertSame('2.35',Typing::type_float_before(2.345,['db_decimals'=>2]));
  self::assertSame('red,blue',Typing::type_set_before(['red','blue'],['data_type'=>'set','options'=>['red','blue']]));
  self::assertSame(['red','blue'],Typing::type_set_after('red,blue'));
  self::assertSame(1,Typing::type_bool_to_int(true));
  self::assertSame(0,Typing::type_bool_to_int(false));
  self::assertTrue(Typing::type_bool_from_int('1'));
  self::assertFalse(Typing::type_bool_from_int('0'));
 }
 public static function invalid(): array {
  return [['type_string',[],[]],['type_integer',[],[]],['type_integer',4,['min'=>5]],['type_integer',6,['max'=>5]],['type_float_before',[],[]],['type_set_before','red,blue',['data_type'=>'enum','options'=>['red','blue']]],['type_set_before','green',['data_type'=>'set','options'=>['red']]],['type_serialize',['long'],['character_maximum_length'=>1]]];
 }
 #[DataProvider('invalid')]
 public function testInvalid(string $method,mixed $value,array $settings): void {
  $this->expectException(\Orm\InvalidContentType::class);
  Typing::$method($value,$settings);
 }
}
