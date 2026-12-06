<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class ValidationExceptionMatrixTest extends TestCase {
 public static function cases(): array {$r=[];foreach(['Invalid input','Required','Invalid email','0','é'] as $message)foreach([0,1,400,422,500] as $code)foreach([false,true] as $previous)$r[]=[$message,$code,$previous];return $r;}
 #[DataProvider('cases')]
 public function testException(string $message,int $code,bool $previous): void {$cause=$previous?new RuntimeException('cause'):null;$e=new \Orm\ValidationFailed($message,$code,$cause);self::assertSame($message,$e->getMessage());self::assertSame($code,$e->getCode());self::assertSame($cause,$e->getPrevious());self::assertNull($e->get_fieldset());}
}
