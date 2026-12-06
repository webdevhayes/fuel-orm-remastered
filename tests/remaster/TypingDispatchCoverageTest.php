<?php
use PHPUnit\Framework\TestCase;
use Orm\Observer_Typing as Typing;
final class TypingDispatchCoverageTest extends TestCase {
 public function testUnmappedTypesRemainUnchanged(): void {
  $value=['a'=>1];
  self::assertSame($value,Typing::typecast('fixture',$value,[]));
  self::assertSame($value,Typing::typecast('fixture',$value,['data_type'=>'custom_unknown']));
 }
 public function testStringableConversion(): void {
  $value=new class {public function __toString(): string{return 'fixture';}};
  self::assertSame('fixture',Typing::type_string($value,[]));
 }
 public function testIntegerObjectRejected(): void {
  $this->expectException(\Orm\InvalidContentType::class);
  Typing::type_integer(new stdClass(),[]);
 }
}
