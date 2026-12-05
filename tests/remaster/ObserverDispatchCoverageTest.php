<?php
use PHPUnit\Framework\TestCase;
require_once dirname(__DIR__,2).'/classes/observer.php';
final class CoverageObserverFixture extends \Orm\Observer {
 public array $events = [];
 public function __construct(public string $modelClass) {}
 public function before_save(object $model): void { $this->events[] = $model; }
}
final class ObserverDispatchCoverageTest extends TestCase {
 public function testInstancesAreScopedByModel(): void {
  $a = CoverageObserverFixture::instance(stdClass::class);
  self::assertSame($a, CoverageObserverFixture::instance(stdClass::class));
  self::assertNotSame($a, CoverageObserverFixture::instance(ArrayObject::class));
  self::assertSame(stdClass::class,$a->modelClass);
 }
 public function testDispatchAndUnknownEvent(): void {
  $model = new ArrayObject();
  $observer = CoverageObserverFixture::instance(ArrayObject::class);
  $observer->events = [];
  CoverageObserverFixture::orm_notify($model,'before_save');
  CoverageObserverFixture::orm_notify($model,'unknown_event');
  self::assertSame([$model],$observer->events);
 }
}
