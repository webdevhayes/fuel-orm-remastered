<?php
use PHPUnit\Framework\TestCase;
final class ObserverCreatedAtDefaultsTest extends TestCase {
 public function testDefaults(): void {$old=\Orm\Observer_CreatedAt::$mysql_timestamp;$property=\Orm\Observer_CreatedAt::$property;try{\Orm\Observer_CreatedAt::$mysql_timestamp=false;\Orm\Observer_CreatedAt::$property='created_at';$observer=new \Orm\Observer_CreatedAt(CreatedAtMatrixModel::class);self::assertFalse((new ReflectionProperty($observer,'_mysql_timestamp'))->getValue($observer));self::assertSame('created_at',(new ReflectionProperty($observer,'_property'))->getValue($observer));self::assertTrue((new ReflectionProperty($observer,'_overwrite'))->getValue($observer));}finally{\Orm\Observer_CreatedAt::$mysql_timestamp=$old;\Orm\Observer_CreatedAt::$property=$property;}}
}
