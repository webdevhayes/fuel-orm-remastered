<?php
use PHPUnit\Framework\TestCase;
use Orm\Observer_Typing as Typing;
final class TypingLocaleCoverageTest extends TestCase {
 public function testLocaleModes(): void {
  $old=Typing::$use_locale;$locale=setlocale(LC_NUMERIC,0);
  try {setlocale(LC_NUMERIC,'C');foreach([true,false] as $mode){Typing::$use_locale=$mode;self::assertSame('12.50',Typing::type_decimal_after('12.5',[],[]));self::assertSame('12.50',Typing::type_float_before('12.5',['db_decimals'=>2]));}}
  finally {Typing::$use_locale=$old;setlocale(LC_NUMERIC,$locale);}
 }
}
