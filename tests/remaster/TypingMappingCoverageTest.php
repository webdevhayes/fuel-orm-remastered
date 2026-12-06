<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Orm\Observer_Typing as Typing;
final class TypingMappingCoverageTest extends TestCase {
 public static function mappings(): array {return [['tinyint','42',42],['smallint','42',42],['mediumint','42',42],['bigint','42',42],['integer','42',42],['tinytext',42,'42'],['mediumtext',42,'42'],['longtext',42,'42'],['boolean',true,1]];}
 #[DataProvider('mappings')]
 public function testMapping(string $type,mixed $input,mixed $expected): void {self::assertSame($expected,Typing::typecast('value',$input,['data_type'=>$type]));}
 public function testAfterLoad(): void {self::assertSame(2.5,Typing::typecast('value','2.5',['data_type'=>'double'],'after'));self::assertTrue(Typing::typecast('value','1',['data_type'=>'boolean'],'after'));self::assertSame('1.20',Typing::typecast('value','1.2',['data_type'=>'decimal:2'],'after'));}
}
