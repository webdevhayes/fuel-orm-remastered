<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class TypingZeroMemberTest extends TestCase {
 public static function cases(): array {$r=[];foreach(['enum','set'] as $type)foreach(['red','blue','green','yellow','black','white','orange'] as $other)foreach([true,false] as $allow)foreach([true,false] as $array)$r[]=[$type,$other,$allow,$array];return $r;}
 #[DataProvider('cases')]
 public function testZero(string $type,string $other,bool $allow,bool $array): void {
 $options=[$other];if($allow)$options[]='0';
 $members=$type==='set'?['0',$other]:['0'];$input=$array?$members:implode(',',$members);
 if(!$allow)$this->expectException(\Orm\InvalidContentType::class);
 $result=\Orm\Observer_Typing::type_set_before($input,['data_type'=>$type,'options'=>$options]);
 self::assertSame(implode(',',$members),$result);
 }
}
