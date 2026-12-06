<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Orm\Observer_Typing as Typing;
final class TypingIntegerRangeMatrixTest extends TestCase {
 public static function valid(): array {return [[-128,-128,127],[127,-128,127],[0,0,255],[255,0,255],['32767',-32768,32767],['-32768',-32768,32767],[2147483647,-2147483648,2147483647]];}
 #[DataProvider('valid')]
 public function testValid(mixed $value,int $min,int $max): void {self::assertSame((int)$value,Typing::type_integer($value,['min'=>$min,'max'=>$max]));}
 public static function invalid(): array {return [[-129,-128,127],[128,-128,127],[-1,0,255],[256,0,255],[-32769,-32768,32767],[32768,-32768,32767],[2147483648,-2147483648,2147483647]];}
 #[DataProvider('invalid')]
 public function testInvalid(int $value,int $min,int $max): void {$this->expectException(\Orm\InvalidContentType::class);Typing::type_integer($value,['min'=>$min,'max'=>$max]);}
}
