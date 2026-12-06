<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CompositeIdentityCollisionTest extends TestCase
{
    public static function collisions(): array
    {
        $cases = [];
        foreach (['a','0','é','%','[',']','%5B','x y','日本',''] as $prefix) {
            foreach (['b','0','%5D','[x]',''] as $suffix) {
                $cases[] = [$prefix.']['.$suffix,'end',$prefix,$suffix.'][end'];
            }
        }
        return $cases;
    }

    #[DataProvider('collisions')]
    public function testDistinctCompositeIdentities(string $a,string $b,string $c,string $d): void
    {
        $left = ['id'=>$a,'tenant'=>$b];
        $right = ['id'=>$c,'tenant'=>$d];
        $key = IdentityCollisionModel::implode_pk($left);
        self::assertNotSame($key,IdentityCollisionModel::implode_pk($right));
        self::assertSame($key,IdentityCollisionModel::implode_pk((object)$left));
        self::assertSame(IdentityCollisionModel::implode_pk($right),IdentityCollisionModel::implode_pk((object)$right));
    }
}

final class IdentityCollisionModel extends \Orm\Model
{
    protected static $_primary_key = ['id','tenant'];
    protected static $_properties = ['id','tenant'];
}
