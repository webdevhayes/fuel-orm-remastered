<?php
use PHPUnit\Framework\TestCase;
use Orm\Observer_Typing as Typing;
final class TypingSerializationCoverageTest extends TestCase {
 public function testJsonModes(): void {
  $data=['name'=>'test','values'=>[1,2]];
  $json=Typing::type_json_encode($data,[]);
  self::assertSame($data,Typing::type_json_decode($json,['json_assoc'=>true]));
  self::assertSame('test',Typing::type_json_decode($json,[])->name);
  self::assertNull(Typing::type_json_decode('{invalid',[]));
 }
 public function testJsonLengthLimit(): void {
  $this->expectException(\Orm\InvalidContentType::class);
  Typing::type_json_encode(['long'],['character_maximum_length'=>1]);
 }
 public function testSerializationPolicy(): void {
  self::assertSame([],Typing::type_unserialize(''));
  self::assertSame(['x'=>1],Typing::type_unserialize(Typing::type_serialize(['x'=>1],[])));
  $serialized=serialize((object)['x'=>1]);
  self::assertInstanceOf(__PHP_Incomplete_Class::class,Typing::type_unserialize($serialized));
  self::assertInstanceOf(stdClass::class,Typing::type_unserialize($serialized,['unserialize_allowed_classes'=>[stdClass::class]]));
 }
 public function testInvalidAllowlist(): void {
  $this->expectException(\Orm\InvalidContentType::class);
  Typing::type_unserialize('a:0:{}',['unserialize_allowed_classes'=>true]);
 }
 public function testZeroDate(): void {
  self::assertNull(Typing::type_time_decode('0000-00-00 00:00:00',['data_type'=>'datetime']));
  $this->expectException(\Orm\InvalidContentType::class);
  Typing::type_time_decode('0000-00-00 00:00:00',['data_type'=>'datetime','null'=>false]);
 }
}
