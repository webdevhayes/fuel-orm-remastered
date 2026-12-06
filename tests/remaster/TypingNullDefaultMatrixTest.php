<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Orm\Observer_Typing as Typing;
final class TypingNullDefaultMatrixTest extends TestCase {
 public static function cases(): array {return [['int','42',42],['integer','-1',-1],['tinyint','127',127],['smallint','32767',32767],['mediumint','100',100],['bigint','1000',1000],['bool',true,1],['boolean',false,0],['varchar','hello','hello'],['text','é','é'],['tinytext','a','a'],['mediumtext','b','b'],['longtext','c','c'],['unknown',false,false],['unknown',0,0],['unknown',[],[]],['unknown','', ''],['int',0,0],['varchar','0','0'],['boolean',1,1]];}
 #[DataProvider('cases')]
 public function testDefault(string $type,mixed $default,mixed $expected): void {self::assertSame($expected,Typing::typecast('fixture',null,['data_type'=>$type,'null'=>false,'default'=>$default]));}
 public static function nullableCases(): array {return [['int'],['bool'],['varchar'],['json'],['serialize']];}
 #[DataProvider('nullableCases')]
 public function testNullable(string $type): void {self::assertNull(Typing::typecast('fixture',null,['data_type'=>$type,'null'=>true]));}
}
