<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TimestampObserverBehaviorMatrixTest extends TestCase
{
    public static function creationCases(): array
    {
        $cases = [];
        foreach ([false,true] as $mysql) {
            foreach ([false,true] as $overwrite) {
                foreach ([null,0,'',123,'2001-01-01 00:00:00'] as $initial) {
                    $cases[] = [$mysql,$overwrite,$initial];
                }
            }
        }
        return $cases;
    }

    #[DataProvider('creationCases')]
    public function testCreationTimestamp(bool $mysql, bool $overwrite, mixed $initial): void
    {
        $model = new TimestampMatrixModel(['stamp'=>$initial], true, null, false);
        TimestampMatrixModel::$settings = ['property'=>'stamp','mysql_timestamp'=>$mysql,'overwrite'=>$overwrite];
        $observer = new \Orm\Observer_CreatedAt(TimestampMatrixModel::class);
        $before = \Date::time()->get_timestamp();
        $observer->before_insert($model);
        if (!$overwrite && !empty($initial)) {
            self::assertSame($initial, $model->stamp);
        } else {
            $this->assertTimestamp($model->stamp, $mysql, $before);
        }
    }

    public static function updateCases(): array
    {
        $cases = [];
        foreach ([false,true] as $mysql) {
            foreach ([false,true] as $changed) {
                foreach ([null,0,123,'2001-01-01 00:00:00',''] as $initial) {
                    $cases[] = [$mysql,$changed,$initial];
                }
            }
        }
        return $cases;
    }

    #[DataProvider('updateCases')]
    public function testUpdateTimestamp(bool $mysql, bool $changed, mixed $initial): void
    {
        $model = new TimestampMatrixModel(['id'=>1,'stamp'=>$initial,'title'=>'original'], false, null, false);
        if ($changed) {
            $model->title = 'updated';
        }
        TimestampMatrixModel::$settings = ['property'=>'stamp','mysql_timestamp'=>$mysql];
        $observer = new \Orm\Observer_UpdatedAt(TimestampMatrixModel::class);
        $before = \Date::time()->get_timestamp();
        $observer->before_update($model);
        if ($changed) {
            $this->assertTimestamp($model->stamp, $mysql, $before);
        } else {
            self::assertSame($initial, $model->stamp);
        }
    }

    public static function saveCases(): array
    {
        return array_slice(self::updateCases(), 10);
    }

    #[DataProvider('saveCases')]
    public function testBeforeSaveDelegates(bool $mysql, bool $changed, mixed $initial): void
    {
        $model = new TimestampMatrixModel(['id'=>1,'stamp'=>$initial,'title'=>'original'], false, null, false);
        if ($changed) {
            $model->title = 'updated';
        }
        TimestampMatrixModel::$settings = ['property'=>'stamp','mysql_timestamp'=>$mysql];
        $observer = new \Orm\Observer_UpdatedAt(TimestampMatrixModel::class);
        $before = \Date::time()->get_timestamp();
        $observer->before_save($model);
        if ($changed) {
            $this->assertTimestamp($model->stamp, $mysql, $before);
        } else {
            self::assertSame($initial, $model->stamp);
        }
    }

    private function assertTimestamp(mixed $value, bool $mysql, int $before): void
    {
        if ($mysql) {
            self::assertIsString($value);
            self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value);
        } else {
            self::assertIsInt($value);
            self::assertGreaterThanOrEqual($before, $value);
            self::assertLessThanOrEqual(\Date::time()->get_timestamp(), $value);
        }
    }
}

final class TimestampMatrixModel extends \Orm\Model
{
    protected static $_properties = ['id','stamp','title'];
    protected static $_table_name = 'timestamp_matrix_fixture';
    public static $settings = [];

    public static function observers($specific = null, $default = null)
    {
        return $specific === null ? [] : self::$settings;
    }
}
