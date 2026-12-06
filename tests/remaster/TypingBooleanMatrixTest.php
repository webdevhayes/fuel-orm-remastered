<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Orm\Observer_Typing as Typing;
final class TypingBooleanMatrixTest extends TestCase {
 public static function cases(): array {return [[true,1],[false,0],[1,1],[0,0],['1',1],['0',0]];}
 #[DataProvider('cases')]
 public function testBoolean(mixed $value,int $expected): void {self::assertSame($expected,Typing::typecast('flag',$value,['data_type'=>'boolean']));self::assertSame((bool)$expected,Typing::typecast('flag',$expected,['data_type'=>'boolean'],'after'));}
}
