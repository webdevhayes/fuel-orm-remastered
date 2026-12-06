<?php
use PHPUnit\Framework\TestCase;
use Orm\Observer_Typing as Typing;
final class TypingJsonRoundTripTest extends TestCase {
 public function testNestedJson(): void {$v=['nested'=>['enabled'=>true,'count'=>0],'text'=>'é'];$s=Typing::typecast('payload',$v,['data_type'=>'json']);self::assertSame($v,Typing::typecast('payload',$s,['data_type'=>'json','json_assoc'=>true],'after'));}
 public function testInvalidJson(): void {self::assertNull(Typing::type_json_decode('{',['json_assoc'=>true]));}
}
