<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class UpdatedAtSingularFixture extends \Orm\Model {
 protected static $_properties=['id','updated_at'];
 protected static $_table_name='updated_singular_fixture';
 public static array $options=[];
 public bool $changed=false;
 public bool $fetched=false;
 public $related=null;
 public static function observers($specific=null,$default=null){return $specific===\Orm\Observer_UpdatedAt::class?self::$options:[];}
 public function is_changed($property=null,$observe=false,$recurse=false){return $this->changed;}
 public function is_fetched($relation){return $this->fetched;}
 public static function relations($specific=false){return $specific==='fixture_relation'?new class {public function is_singular(){return true;}}:($specific===false?[]:false);}
 public function &__get($name){if($name==='fixture_relation')return $this->related;return parent::__get($name);}
}
final class UpdatedAtSingularRelationTest extends TestCase {
 public static function cases(): array {$r=[];foreach([true,false] as $fetched)foreach([true,false] as $changed)foreach([null,true,false] as $related)foreach([0,1,123,456,789] as $initial)$r[]=[$fetched,$changed,$related,$initial];return $r;}
 #[DataProvider('cases')]
 public function testOptionalRelation(bool $fetched,bool $changed,?bool $related,int $initial): void {
 UpdatedAtSingularFixture::$options=['relations'=>['fixture_relation']];
 try{$m=UpdatedAtSingularFixture::forge(['updated_at'=>$initial]);$m->fetched=$fetched;$m->changed=$changed;
 if($related!==null){$child=(new ReflectionClass(UpdatedAtSingularFixture::class))->newInstanceWithoutConstructor();$child->changed=$related;$m->related=$child;}
 $o=new \Orm\Observer_UpdatedAt(UpdatedAtSingularFixture::class);$before=time();$o->before_update($m);
 if($changed||($fetched&&$related===true)){self::assertGreaterThanOrEqual($before,$m->updated_at);self::assertLessThanOrEqual(time(),$m->updated_at);}else self::assertSame($initial,$m->updated_at);
 }finally{UpdatedAtSingularFixture::$options=[];}
 }
}
