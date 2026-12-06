<?php
use PHPUnit\Framework\TestCase;
final class ObserverCreatedAtDefaultPropertyTest extends TestCase {
 public function testDefaultTimestamp(): void {$model=CreatedAtMatrixModel::forge(['created_at'=>0]);$observer=new \Orm\Observer_CreatedAt(CreatedAtMatrixModel::class);$before=time();$observer->before_insert($model);self::assertGreaterThanOrEqual($before,$model->created_at);self::assertLessThanOrEqual(time(),$model->created_at);}
}
