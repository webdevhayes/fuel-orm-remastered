<?php
use PHPUnit\Framework\TestCase;
use Orm\Observer_Typing as Typing;
final class TypingSerializationBoundaryTest extends TestCase {
 public function testExactLength(): void {$v=['a'=>1];$s=serialize($v);self::assertSame($s,Typing::type_serialize($v,['character_maximum_length'=>strlen($s)]));self::assertSame($v,Typing::type_unserialize($s));}
 public function testInvalidAllowlistType(): void {$this->expectException(\Orm\InvalidContentType::class);Typing::type_unserialize('a:0:{}',['unserialize_allowed_classes'=>true]);}
}
