<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ModelIdentityLifecycleMatrixTest extends TestCase
{
    public static function singleKeys(): array
    {
        return [[0,'0'],[1,'1'],[-1,'-1'],['',''],['001','001'],['abc','abc'],['é','é'],[false,''],[true,'1'],[null,null]];
    }

    #[DataProvider('singleKeys')]
    public function testSingleArrayKey(mixed $value, ?string $expected): void
    {
        self::assertSame($expected, IdentityMatrixSingle::implode_pk(['id'=>$value]));
    }

    #[DataProvider('singleKeys')]
    public function testSingleObjectKey(mixed $value, ?string $expected): void
    {
        self::assertSame($expected ?? '', IdentityMatrixSingle::implode_pk((object)['id'=>$value]));
    }

    public static function compositeKeys(): array
    {
        return [
            [1,2,'[1][2]'],[0,0,'[0][0]'],['01','02','[01][02]'],
            ['a','b','[a][b]'],['','x','[][x]'],['é','日本','[é][日本]'],
            [null,1,null],[1,null,null],[null,null,null],[-1,2,'[-1][2]'],
        ];
    }

    #[DataProvider('compositeKeys')]
    public function testCompositeArrayKey(mixed $a,mixed $b,?string $expected): void
    {
        self::assertSame($expected, IdentityMatrixComposite::implode_pk(['id'=>$a,'tenant'=>$b]));
    }

    #[DataProvider('compositeKeys')]
    public function testCompositeObjectKey(mixed $a,mixed $b,?string $expected): void
    {
        self::assertSame($expected, IdentityMatrixComposite::implode_pk((object)['id'=>$a,'tenant'=>$b]));
    }

    public static function lifecycle(): array
    {
        $cases = [];
        foreach ([true,false] as $new) {
            foreach ([0,1,2,3,4] as $id) {
                $cases[] = [$new,$id];
            }
        }
        return $cases;
    }

    #[DataProvider('lifecycle')]
    public function testLifecycleState(bool $new,int $id): void
    {
        $model = new IdentityMatrixSingle(['id'=>$id],$new,null,false);
        self::assertSame($new,$model->is_new());
        $model->freeze();
        self::assertTrue($model->frozen());
        $model->unfreeze();
        self::assertFalse($model->frozen());
        self::assertSame($model,$model->sanitize());
        self::assertTrue($model->sanitized());
        self::assertSame($model,$model->unsanitize());
        self::assertFalse($model->sanitized());
    }
}

final class IdentityMatrixSingle extends \Orm\Model
{
    protected static $_properties = ['id'];
    protected static $_table_name = 'identity_matrix_single';
}

final class IdentityMatrixComposite extends \Orm\Model
{
    protected static $_properties = ['id','tenant'];
    protected static $_primary_key = ['id','tenant'];
    protected static $_table_name = 'identity_matrix_composite';
}
