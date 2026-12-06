<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Orm\Observer_Typing as Typing;
final class TypingCustomDispatchMatrixTest extends TestCase {
 public static function values(): array {return [[0],[false],[''],[null],[['nested'=>1]]];}
 #[DataProvider('values')]
 public function testUnknownType(mixed $value): void {self::assertSame($value,Typing::typecast('field',$value,['data_type'=>'unknown_fixture'],'after'));}
 public function testCustomMapping(): void {$old=Typing::$type_mappings;try{Typing::$type_mappings['fixture_integer']='int';self::assertSame(42,Typing::typecast('field','42',['data_type'=>'fixture_integer']));}finally{Typing::$type_mappings=$old;}}
 public function testCustomHandler(): void {$old=Typing::$type_methods;try{Typing::$type_methods['fixture']=['before'=>static fn($v,$s)=>$v.$s['suffix']];self::assertSame('ab',Typing::typecast('field','a',['data_type'=>'fixture','suffix'=>'b']));self::assertSame('a',Typing::typecast('field','a',['data_type'=>'fixture'],'after'));}finally{Typing::$type_methods=$old;}}
}
