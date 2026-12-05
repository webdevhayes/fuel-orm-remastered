<?php
use PHPUnit\Framework\TestCase;
final class TypingNullCoverageTest extends TestCase {
 public function testNullableAndUntypedValues(): void {
  self::assertNull(\Orm\Observer_Typing::typecast('value',null,['null'=>true]));
  self::assertNull(\Orm\Observer_Typing::typecast('value',null,['null'=>false],'after'));
  self::assertSame('default',\Orm\Observer_Typing::typecast('value',null,['null'=>false,'default'=>'default']));
  self::assertSame('raw',\Orm\Observer_Typing::typecast('value','raw',[]));
  self::assertSame('raw',\Orm\Observer_Typing::typecast('value','raw',['data_type'=>'unknown']));
 }
 public function testRequiredValueRejectsNull(): void {
  $this->expectException(\Orm\InvalidContentType::class);
  \Orm\Observer_Typing::typecast('required',null,['null'=>false]);
 }
}
