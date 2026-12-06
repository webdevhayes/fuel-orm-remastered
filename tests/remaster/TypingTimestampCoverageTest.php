<?php
use PHPUnit\Framework\TestCase;
use Orm\Observer_Typing as Typing;
final class TypingTimestampCoverageTest extends TestCase {
 public function testUnixTimestampRoundTrip(): void {
  $date=Typing::type_time_decode(1700000000,['data_type'=>'time_unix']);
  self::assertInstanceOf(\Fuel\Core\Date::class,$date);
  self::assertSame(1700000000,Typing::type_time_encode($date,['data_type'=>'time_unix']));
 }
 public function testDateFormats(): void {
  $date=\Fuel\Core\Date::forge(1700000000);
  foreach(['date'=>'%Y-%m-%d','datetime'=>'%Y-%m-%d %H:%M:%S','time'=>'%H:%M:%S','time_mysql'=>'mysql'] as $type=>$pattern){
   self::assertSame($date->format($pattern),Typing::type_time_encode($date,['data_type'=>$type]));
  }
 }
}
