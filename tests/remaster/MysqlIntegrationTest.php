<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Optional real-service smoke tests. The configured database must be disposable. */
final class MysqlIntegrationTest extends TestCase
{
	public static function drivers(): array
	{
		return array('PDO MySQL' => array('pdo'), 'MySQLi' => array('mysqli'));
	}

	#[DataProvider('drivers')]
	public function testMysqlHydrationPersistenceAndCompositeCascade(string $driver): void
	{
		$dsn = getenv('FUEL_TEST_MYSQL_DSN');
		if ( ! $dsn)
		{
			self::markTestSkipped('Set FUEL_TEST_MYSQL_DSN for an isolated MySQL/MariaDB test database.');
		}
		self::assertStringStartsWith('mysql:', $dsn);
		$config = array('type' => $driver, 'identifier' => '`', 'charset' => 'utf8mb4', 'profiling' => false);
		$config['connection'] = array('dsn' => $dsn, 'username' => getenv('FUEL_TEST_MYSQL_USER') ?: 'root', 'password' => getenv('FUEL_TEST_MYSQL_PASSWORD') ?: '');
		if ($driver === 'mysqli')
		{
			foreach (explode(';', substr($dsn, 6)) as $part)
			{
				$pair = explode('=', $part, 2);
				if (count($pair) === 2)
				{
					$key = array('host' => 'hostname', 'dbname' => 'database')[$pair[0]] ?? $pair[0];
					$config['connection'][$key] = $pair[1];
				}
			}
		}
		$name = 'orm-mysql-'.bin2hex(random_bytes(6));
		$prefix = 'orm_regression_'.bin2hex(random_bytes(6));
		$db = Database_Connection::instance($name, $config);
		MysqlParentFixture::$testTable = $prefix.'_parents';
		MysqlChildFixture::$testTable = $prefix.'_children';
		MysqlParentFixture::set_connection($name);
		MysqlChildFixture::set_connection($name);
		Orm\Model::flush_cache(null);
		try
		{
			$db->query(DB::UPDATE, 'CREATE TABLE `'.MysqlParentFixture::table().'` (id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY, title VARCHAR(250)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4', false);
			$db->query(DB::UPDATE, 'CREATE TABLE `'.MysqlChildFixture::table().'` (parent_id INTEGER NOT NULL, locale VARCHAR(8) NOT NULL, value VARCHAR(250), PRIMARY KEY (parent_id, locale)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4', false);
			$parent = MysqlParentFixture::forge(array('title' => str_repeat('a', 249)."\u{00A0}suffix"));
			self::assertTrue($parent->save(null, true));
			$id = $parent->id;
			self::assertSame(str_repeat('a', 249)."\u{00A0}", $parent->title);
			Orm\Model::flush_cache(null);
			$parent = MysqlParentFixture::query()->related('children')->where('id', $id)->get_one();
			$lastQuery = $db->last_query;
			self::assertSame(array(), $parent->children);
			self::assertSame($lastQuery, $db->last_query, 'Empty eager relation must not issue another SELECT.');

			DB::insert(MysqlChildFixture::table())->columns(array('parent_id', 'locale', 'value'))->values(array($id, 'en', 'original'))->execute($name);
			Orm\Model::flush_cache(null);
			$parent = MysqlParentFixture::query()->related('children')->where('id', $id)->get_one();
			self::assertCount(1, $parent->children);
			$parent->title = 'unsaved title';
			$again = MysqlParentFixture::query()->related('children')->where('id', $id)->get_one();
			self::assertSame($parent, $again);
			self::assertSame('unsaved title', $again->title);
			self::assertTrue($parent->save(null, true));
			self::assertSame('unsaved title', DB::select('title')->from(MysqlParentFixture::table())->where('id', $id)->execute($name)->get('title'));

			self::assertSame($parent, $parent->delete(true, true));
			self::assertFalse($db->in_transaction());
			self::assertSame(0, (int) DB::select(DB::expr('COUNT(*) AS total'))->from(MysqlParentFixture::table())->execute($name)->get('total'));
			self::assertSame(0, (int) DB::select(DB::expr('COUNT(*) AS total'))->from(MysqlChildFixture::table())->execute($name)->get('total'));
		}
		finally
		{
			$db->in_transaction() and $db->rollback_transaction();
			foreach (array(MysqlChildFixture::table(), MysqlParentFixture::table()) as $table)
			{
				$db->query(DB::UPDATE, 'DROP TABLE IF EXISTS `'.$table.'`', false);
			}
			$db->disconnect();
			Orm\Model::flush_cache(null);
		}
	}
}

class MysqlParentFixture extends Orm\Model
{
	public static string $testTable;
	protected static $_connection;
	protected static $_properties = array('id', 'title' => array('data_type' => 'varchar', 'character_maximum_length' => 250));
	protected static $_has_many = array('children' => array('model_to' => 'MysqlChildFixture', 'key_from' => 'id', 'key_to' => 'parent_id', 'cascade_delete' => true));
	protected static $_observers = array('Orm\\Observer_Typing' => array('events' => array('before_save')));
	public static function table() { return static::$testTable; }
}

class MysqlChildFixture extends Orm\Model
{
	public static string $testTable;
	protected static $_connection;
	protected static $_primary_key = array('parent_id', 'locale');
	protected static $_properties = array('parent_id', 'locale', 'value');
	public static function table() { return static::$testTable; }
}
