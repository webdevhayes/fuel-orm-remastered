<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class UpdatedAtMatrixModel extends \Orm\Model {
 protected static $_properties=['id','updated_at','custom_at'];
 protected static $_table_name='updated_at_fixture';
 public static array $options=[];
 public bool $changed=false;
 public static function observers($specific=null,$default=null){return $specific===\Orm\Observer_UpdatedAt::class?self::$options:[];}
 public function is_changed($property=null,$observe=false,$recurse=false){return $this->changed;}
}
final class UpdatedAtObserverMatrixTest extends TestCase {
 public static function cases(): array {$r=[];foreach(['updated_at','custom_at'] as $property)foreach([false,true] as $mysql)foreach([false,true] as $changed)foreach([0,123,456] as $initial)$r[]=[$property,$mysql,$changed,$initial];return $r;}
 #[DataProvider('cases')]
 public function testUpdate(string $property,bool $mysql,bool $changed,int $initial): void {UpdatedAtMatrixModel::$options=['property'=>$property,'mysql_timestamp'=>$mysql];try{$m=UpdatedAtMatrixModel::forge([$property=>$initial]);$m->changed=$changed;$o=new \Orm\Observer_UpdatedAt(UpdatedAtMatrixModel::class);$before=time();$o->before_save($m);if(!$changed)self::assertSame($initial,$m->$property);elseif($mysql)self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',$m->$property);else{self::assertGreaterThanOrEqual($before,$m->$property);self::assertLessThanOrEqual(time(),$m->$property);}}finally{UpdatedAtMatrixModel::$options=[];}}
 public function testUnknownRelation(): void {$m=UpdatedAtMatrixModel::forge();$o=new \Orm\Observer_UpdatedAt(UpdatedAtMatrixModel::class);$this->expectException(InvalidArgumentException::class);(new ReflectionMethod($o,'relation_changed'))->invoke($o,$m,'missing');}
}
