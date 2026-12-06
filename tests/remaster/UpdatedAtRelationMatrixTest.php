<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class UpdatedAtRelationFixture extends \Orm\Model {
 protected static $_properties=['id','updated_at'];
 protected static $_table_name='updated_relation_fixture';
 public static array $options=[];
 public bool $changed=false;
 public bool $fetched=false;
 public bool $singular=false;
 public array $related=[];
 public static function observers($specific=null,$default=null){return $specific===\Orm\Observer_UpdatedAt::class?self::$options:[];}
 public function is_changed($property=null,$observe=false,$recurse=false){return $this->changed;}
 public function is_fetched($relation){return $this->fetched;}
 public static function relations($specific=false){return $specific==='fixture_relation'?new class {public function is_singular(){return false;}}:($specific===false?[]:false);}
 public function &__get($name){if($name==='fixture_relation')return $this->related;return parent::__get($name);}
}
final class UpdatedAtRelationMatrixTest extends TestCase {
 public static function cases(): array {$r=[];foreach([false,true] as $fetched)foreach([false,true] as $changed)foreach([[],[false],[true],[false,true],[false,false]] as $related)foreach([0,123,456] as $initial)$r[]=[$fetched,$changed,$related,$initial];return $r;}
 #[DataProvider('cases')]
 public function testRelation(bool $fetched,bool $changed,array $related,int $initial): void {UpdatedAtRelationFixture::$options=['relations'=>['fixture_relation']];try{$m=UpdatedAtRelationFixture::forge(['updated_at'=>$initial]);$m->fetched=$fetched;$m->changed=$changed;foreach($related as $flag){$child=(new ReflectionClass(UpdatedAtRelationFixture::class))->newInstanceWithoutConstructor();$child->changed=$flag;$m->related[]=$child;}$o=new \Orm\Observer_UpdatedAt(UpdatedAtRelationFixture::class);$before=time();$o->before_update($m);if($changed||($fetched&&in_array(true,$related,true))){self::assertGreaterThanOrEqual($before,$m->updated_at);self::assertLessThanOrEqual(time(),$m->updated_at);}else self::assertSame($initial,$m->updated_at);}finally{UpdatedAtRelationFixture::$options=[];}}
}
