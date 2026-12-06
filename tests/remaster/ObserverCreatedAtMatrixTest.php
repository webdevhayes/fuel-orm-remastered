<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class CreatedAtMatrixModel extends \Orm\Model {
 protected static $_properties=['id','created_at','custom_at'];
 protected static $_table_name='created_at_fixture';
 public static array $fixtureOptions=[];
 public static function observers($specific=null,$default=null){return $specific === \Orm\Observer_CreatedAt::class ? self::$fixtureOptions : [];}
}
final class ObserverCreatedAtMatrixTest extends TestCase {
 public static function cases(): array {return [[true,123,false,'created_at'],[false,123,false,'created_at'],[false,0,false,'created_at'],[true,0,true,'created_at'],[true,0,false,'custom_at'],[false,123,false,'custom_at']];}
 #[DataProvider('cases')]
 public function testTimestamp(bool $overwrite,int $initial,bool $mysql,string $property): void {
 CreatedAtMatrixModel::$fixtureOptions=['overwrite'=>$overwrite,'mysql_timestamp'=>$mysql,'property'=>$property];
 try {$model=CreatedAtMatrixModel::forge([$property=>$initial]);$observer=new \Orm\Observer_CreatedAt(CreatedAtMatrixModel::class);$before=time();$observer->before_insert($model);$value=$model->$property;if(!$overwrite&&$initial){self::assertSame($initial,$value);}elseif($mysql){self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',$value);}else{self::assertGreaterThanOrEqual($before,$value);self::assertLessThanOrEqual(time(),$value);}}
 finally{CreatedAtMatrixModel::$fixtureOptions=[];}
 }
}
