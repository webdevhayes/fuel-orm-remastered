<?php
use PHPUnit\Framework\TestCase;
use Orm\Observer_Typing as Typing;
final class TypingDecimalCoverageTest extends TestCase {
 public function testDecimalFormats(): void {
  self::assertSame('1.24',Typing::type_decimal_before(1.235,['db_decimals'=>2]));
  self::assertSame('1.235',Typing::type_decimal_before(1.2346,['data_type'=>'decimal:3']));
  self::assertSame('1.20',Typing::type_decimal_after('1.2',[],[]));
  self::assertSame('1.200',Typing::type_decimal_after('1.2',[],[[],['3']]));
 }
 public function testNonNumericDecimal(): void {
  $this->expectException(\Orm\InvalidContentType::class);
  Typing::type_decimal_after('invalid',[],[]);
 }
 public function testArrayDecimal(): void {
  $this->expectException(\Orm\InvalidContentType::class);
  Typing::type_decimal_before([],[]);
 }
}
