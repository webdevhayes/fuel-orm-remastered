<?php

namespace Orm\Tests\Remaster;

use PHPUnit\Framework\TestCase;

final class SoftModelTest extends TestCase
{
	private $database;

	protected function setUp(): void
	{
		\Orm\Model::flush_cache(null);
		$name = 'orm-soft-'.bin2hex(random_bytes(6));
		$this->database = \Database_Connection::instance($name, array(
			'type' => 'pdo', 'connection' => array('dsn' => 'sqlite::memory:', 'username' => null, 'password' => null),
			'identifier' => '"', 'charset' => null, 'profiling' => false,
		));
		SoftParentFixture::useConnection($name);
		SoftChildFixture::useConnection($name);
		SoftChildFixture::$failRestore = false;
		SoftParentFixture::enable_filter();
		SoftChildFixture::enable_filter();
		$this->database->query(0, 'CREATE TABLE soft_parents (id INTEGER PRIMARY KEY, deleted_at INTEGER, title TEXT)', false);
		$this->database->query(0, 'CREATE TABLE soft_children (id INTEGER PRIMARY KEY, parent_id INTEGER, removed_at INTEGER)', false);
		$this->database->query(\DB::INSERT, "INSERT INTO soft_parents VALUES (1, 123, 'deleted'), (2, NULL, 'active')", false);
	}

	protected function tearDown(): void
	{
		$this->database->disconnect();
		\Orm\Model::flush_cache(null);
		SoftParentFixture::enable_filter();
		SoftChildFixture::enable_filter();
		SoftChildFixture::$failRestore = false;
	}

	public function testMissingSingularRelationCanBeRestored(): void
	{
		$model = SoftParentFixture::deleted(1);
		self::assertTrue($model->restore());
		self::assertFalse($model->frozen());
		self::assertNull(SoftParentFixture::find(1)->deleted_at);
		self::assertTrue(SoftChildFixture::get_filter_status());
	}

	public function testRestoreCascadesToExistingSingularRelationAndPreservesDisabledFilter(): void
	{
		$this->database->query(\DB::INSERT, 'INSERT INTO soft_children VALUES (10, 1, 123)', false);
		$model = SoftParentFixture::deleted(1);
		SoftChildFixture::disable_filter();
		self::assertTrue($model->restore());
		self::assertFalse(SoftChildFixture::get_filter_status());
		self::assertNull(SoftChildFixture::find(10)->removed_at);
	}

	public function testCascadeFailureRestoresFilterAndThawsParent(): void
	{
		$this->database->query(\DB::INSERT, 'INSERT INTO soft_children VALUES (10, 1, 123)', false);
		$model = SoftParentFixture::deleted(1);
		SoftChildFixture::$failRestore = true;
		try
		{
			$model->restore();
			self::fail('The child restore must fail.');
		}
		catch (\RuntimeException $exception)
		{
			self::assertSame('restore failed', $exception->getMessage());
			self::assertTrue(SoftChildFixture::get_filter_status());
			self::assertFalse($model->frozen());
			self::assertSame(123, $model->deleted_at);
		}
	}

	public function testDeletedLookupPreservesDisabledFilter(): void
	{
		SoftParentFixture::disable_filter();
		self::assertSame('deleted', SoftParentFixture::deleted(1)->title);
		self::assertFalse(SoftParentFixture::get_filter_status());
	}

	public function testFailedDeletedLookupRestoresFilter(): void
	{
		try
		{
			SoftParentFixture::deleted('all', array('where' => array(array('missing_column', 'value'))));
			self::fail('The bad query must fail.');
		}
		catch (\Database_Exception $exception)
		{
			self::assertTrue(SoftParentFixture::get_filter_status());
			self::assertNull(SoftParentFixture::find(1));
		}
	}

	public function testRelatedSoftModelUsesItsOwnDeletedColumn(): void
	{
		$this->database->query(\DB::INSERT, 'INSERT INTO soft_children VALUES (20, 2, 123)', false);
		$model = SoftParentFixture::query()->related('child')->where('id', 2)->get_one();
		self::assertSame('active', $model->title);
		self::assertNull($model->child);
	}

	public function testFailedPurgeDoesNotEnablePermanentDeletionForLaterOperations(): void
	{
		$model = SoftPurgeFailureFixture::forge(array('id' => 1, 'deleted_at' => 123, 'title' => 'deleted'), false);
		try
		{
			$model->purge(false);
			self::fail('The purge must fail.');
		}
		catch (\RuntimeException $exception)
		{
			self::assertSame('purge failed', $exception->getMessage());
			self::assertFalse($model->hardDeleteEnabled());
		}
	}

	public function testSoftQueryWritesToConfiguredWriteConnection(): void
	{
		$name = 'orm-soft-writer-'.bin2hex(random_bytes(6));
		$writer = \Database_Connection::instance($name, array(
			'type' => 'pdo', 'connection' => array('dsn' => 'sqlite::memory:', 'username' => null, 'password' => null),
			'identifier' => '"', 'charset' => null, 'profiling' => false,
		));
		try
		{
			$writer->query(0, 'CREATE TABLE soft_parents (id INTEGER, deleted_at INTEGER, title TEXT)', false);
			$writer->query(\DB::INSERT, "INSERT INTO soft_parents VALUES (2, NULL, 'writer')", false);
			SoftParentFixture::useWriteConnection($name);
			self::assertTrue(SoftParentFixture::query()->where('id', 2)->set('title', 'updated')->update());
			self::assertSame('updated', $writer->query(\DB::SELECT, 'SELECT title FROM soft_parents', false)->get('title'));
			self::assertSame('active', SoftParentFixture::find(2)->title);
		}
		finally
		{
			$writer->disconnect();
		}
	}
}

class SoftParentFixture extends \Orm\Model_Soft
{
	protected static $_connection = null;
	protected static $_write_connection = null;
	protected static $_table_name = 'soft_parents';
	protected static $_properties = array('id', 'deleted_at', 'title');
	protected static $_has_one = array('child' => array('model_to' => SoftChildFixture::class, 'key_from' => 'id', 'key_to' => 'parent_id', 'cascade_delete' => true));
	public static function useConnection($name) { static::$_connection = $name; static::$_write_connection = $name; }
	public static function useWriteConnection($name) { static::$_write_connection = $name; }
}

class SoftChildFixture extends \Orm\Model_Soft
{
	protected static $_connection = null;
	protected static $_write_connection = null;
	protected static $_table_name = 'soft_children';
	protected static $_properties = array('id', 'parent_id', 'removed_at');
	protected static $_soft_delete = array('deleted_field' => 'removed_at');
	public static $failRestore = false;
	public static function useConnection($name) { static::$_connection = $name; static::$_write_connection = $name; }
	public function restore($cascade_restore = null)
	{
		if (static::$failRestore) { throw new \RuntimeException('restore failed'); }
		return parent::restore($cascade_restore);
	}
}

class SoftPurgeFailureFixture extends SoftParentFixture
{
	protected static $_has_one = array();
	protected function delete_self() { throw new \RuntimeException('purge failed'); }
	public function hardDeleteEnabled() { return $this->_disable_soft_delete; }
}
