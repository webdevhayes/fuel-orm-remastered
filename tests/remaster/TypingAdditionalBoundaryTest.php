<?php
use PHPUnit\Framework\TestCase;
use Orm\Observer_Typing as Typing;
final class TypingAdditionalBoundaryTest extends TestCase {
 public function testStringAndFloatBoundaries(): void {
  self::assertSame('abcdef',Typing::type_string('abcdef',['character_maximum_length'=>0]));
  self::assertSame(1.25,Typing::type_float_before(1.25,[]));
  self::assertSame('1.25',Typing::type_float_before(1.25,['data_type'=>'decimal:2']));
 }
 public function testInvalidFloatObject(): void {
  $this->expectException(\Orm\InvalidContentType::class);
  Typing::type_float_after(new stdClass());
 }
 public function testInvalidAllowlistEntry(): void {
  $this->expectException(\Orm\InvalidContentType::class);
  Typing::type_unserialize('a:0:{}',['unserialize_allowed_classes'=>['']]);
 }
 public function testInvalidDecimalObject(): void {
  $this->expectException(\Orm\InvalidContentType::class);
  Typing::type_decimal_after(new stdClass(),[],[]);
 }
}
