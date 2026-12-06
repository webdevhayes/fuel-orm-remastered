<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class SelfObserverMatrixModel extends \Orm\Model {
 protected static $_properties=['id'];
 protected static $_table_name='self_observer_fixture';
 public array $fixtureEvents=[];
 public function _event_before_save(){ $this->fixtureEvents[]='before_save'; }
 public function _event_after_load(){ $this->fixtureEvents[]='after_load'; }
}
final class ObserverSelfMatrixTest extends TestCase {
 public static function events(): array {return [['before_save',['before_save']],['after_load',['after_load']],['unknown',[]],['before_delete',[]]];}
 #[DataProvider('events')]
 public function testDispatch(string $event,array $expected): void {$model=(new ReflectionClass(SelfObserverMatrixModel::class))->newInstanceWithoutConstructor();\Orm\Observer_Self::orm_notify($model,$event);self::assertSame($expected,$model->fixtureEvents);}
}
