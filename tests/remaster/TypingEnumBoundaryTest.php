<?php
use PHPUnit\Framework\TestCase;
use Orm\Observer_Typing as Typing;
final class TypingEnumBoundaryTest extends TestCase {
 public function testEnumRejectsMultipleValues(): void {$this->expectException(\Orm\InvalidContentType::class);Typing::type_set_before(['a','b'],['data_type'=>'enum','options'=>['a','b']]);}
 public function testEnumRejectsUnknownValue(): void {$this->expectException(\Orm\InvalidContentType::class);Typing::type_set_before('c',['data_type'=>'enum','options'=>['a','b']]);}
 public function testEnumAcceptsSingleValue(): void {self::assertSame('a',Typing::type_set_before('a',['data_type'=>'enum','options'=>['a','b']]));}
}
