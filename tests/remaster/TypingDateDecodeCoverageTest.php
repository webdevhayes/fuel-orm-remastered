<?php
use PHPUnit\Framework\TestCase;
use Orm\Observer_Typing as Typing;
final class TypingDateDecodeCoverageTest extends TestCase {
 public function testDateRoundTrip(): void {foreach(['date'=>'2024-02-29','datetime'=>'2024-02-29 12:34:56','time'=>'12:34:56','time_mysql'=>'2024-02-29 12:34:56'] as $type=>$value){$date=Typing::type_time_decode($value,['data_type'=>$type]);self::assertSame($value,Typing::type_time_encode($date,['data_type'=>$type]));}}
}
