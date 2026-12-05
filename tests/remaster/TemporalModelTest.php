<?php

namespace Orm\Tests\Remaster;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class TemporalModelTest extends TestCase
{
	private $database;

	protected function setUp(): void
	{
		\Orm\Model::flush_cache(null);
		$name = 'orm-temporal-'.bin2hex(random_bytes(6));
		$this->database = \Database_Connection::instance($name, array(
			'type' => 'pdo',
			'connection' => array('dsn' => 'sqlite::memory:', 'username' => null, 'password' => null),
			'identifier' => '"', 'charset' => null, 'profiling' => false,
		));
		TemporalCompositeFixture::useConnection($name);
		TemporalCustomKeyFixture::useConnection($name);
		TemporalRelatedFixture::useConnection($name);
		TemporalPlainChildFixture::useConnection($name);
		$this->database->query(0, 'CREATE TABLE temporal_records (tenant INTEGER NOT NULL, code TEXT NOT NULL, started INTEGER NOT NULL, ended INTEGER NOT NULL, title TEXT, PRIMARY KEY (tenant, code, started, ended))', false);
		$this->database->query(0, 'CREATE TABLE temporal_custom (record_key TEXT NOT NULL, temporal_start INTEGER NOT NULL, temporal_end INTEGER NOT NULL, title TEXT, PRIMARY KEY (record_key, temporal_start, temporal_end))', false);
		$this->database->query(0, 'CREATE TABLE temporal_related (id INTEGER NOT NULL, tenant INTEGER, parent_code TEXT, temporal_start INTEGER NOT NULL, temporal_end INTEGER NOT NULL, title TEXT, PRIMARY KEY (id, temporal_start, temporal_end))', false);
		$this->database->query(0, 'CREATE TABLE temporal_plain_children (id INTEGER PRIMARY KEY, parent_tenant INTEGER, parent_code TEXT, title TEXT)', false);
		$this->database->query(\DB::INSERT, "INSERT INTO temporal_records VALUES (1, 'a', 0, 100, 'old'), (1, 'a', 100, 2147483647, 'current'), (2, 'a', 0, 2147483647, 'other tenant'), (1, 'b', 0, 2147483647, 'other record')", false);
		$this->database->query(\DB::INSERT, "INSERT INTO temporal_custom VALUES ('custom', 0, 100, 'old'), ('custom', 100, 2147483647, 'current')", false);
		$this->database->query(\DB::INSERT, "INSERT INTO temporal_related VALUES (10, 1, 'a', 0, 100, 'old child'), (10, 1, 'a', 100, 2147483647, 'current child')", false);
	}

	protected function tearDown(): void
	{
		$this->database->disconnect();
		\Orm\Model::flush_cache(null);
	}

	public function testFindAcceptsCompositeKeysInPropertyOrderAndAssociativeOrder(): void
	{
		self::assertSame('current', TemporalCompositeFixture::find(array(1, 'a'))->title);
		self::assertSame('current', TemporalCompositeFixture::find(array('code' => 'a', 'tenant' => 1))->title);
		self::assertNull(TemporalCompositeFixture::find());
	}

	public function testRevisionLookupsUseEveryNonTimestampKeyAndRespectZero(): void
	{
		self::assertSame('old', TemporalCompositeFixture::find_revision(array('code' => 'a', 'tenant' => 1), 0)->title);
		self::assertSame('current', TemporalCompositeFixture::find_revision(array(1, 'a'), 100)->title);
		self::assertSame('other tenant', TemporalCompositeFixture::find_revision(array(2, 'a'), 50)->title);
		self::assertSame('current', TemporalCompositeFixture::find_revision(array(1, 'a'))->title);
	}

	public function testCustomScalarKeyWorksForCurrentAndHistoricalLookups(): void
	{
		self::assertSame('old', TemporalCustomKeyFixture::find_revision('custom', 50)->title);
		self::assertSame('current', TemporalCustomKeyFixture::find_revision('custom')->title);
	}

	public function testRevisionRangeDoesNotIncludeOtherEntities(): void
	{
		$revisions = TemporalCompositeFixture::find_revisions_between(array('code' => 'a', 'tenant' => 1), 0, 100);
		self::assertCount(2, $revisions);
		self::assertEqualsCanonicalizing(array('old', 'current'), array_map(static fn ($row) => $row->title, array_values($revisions)));
		self::assertCount(1, TemporalCompositeFixture::find_revisions_between(array(1, 'a'), 0, 0));
	}

	public function testPurgeDeletesOnlyAllRevisionsOfTheCompleteIdentity(): void
	{
		$model = TemporalCompositeFixture::find(array(1, 'a'));
		self::assertTrue($model->purge());
		$remaining = $this->database->query(\DB::SELECT, 'SELECT tenant, code FROM temporal_records ORDER BY tenant, code', false)->as_array();
		self::assertSame(array(array('tenant' => 1, 'code' => 'b'), array('tenant' => 2, 'code' => 'a')), $remaining);
	}

	public function testRestoreUsesTheCompleteIdentityAndDoesNotReplaceAnActiveRevision(): void
	{
		$model = TemporalCompositeFixture::find_revision(array(1, 'a'), 50);
		self::assertFalse($model->restore());
		$this->database->query(\DB::DELETE, "DELETE FROM temporal_records WHERE tenant = 1 AND code = 'a' AND ended = 2147483647", false);
		\Orm\Model::flush_cache(null);
		self::assertTrue($model->restore());
		self::assertSame('old', TemporalCompositeFixture::find(array(1, 'a'))->title);
		self::assertSame('other tenant', TemporalCompositeFixture::find(array(2, 'a'))->title);
	}

	public function testIncompleteIdentityFailsBeforeRunningAQuery(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		TemporalCompositeFixture::find_revisions_between(array('tenant' => 1));
	}

	public function testInvalidFindOptionsDoNotLeavePrimaryKeyModeChanged(): void
	{
		try
		{
			TemporalCompositeFixture::find(array(1, 'a'), array('where' => array(array('tenant'))));
			self::fail('Invalid conditions must fail.');
		}
		catch (\FuelException $exception)
		{
			self::assertSame(array('tenant', 'code', 'started', 'ended'), TemporalCompositeFixture::primary_key());
		}
	}

	public function testTemporalRelationsUseTheirOwnColumnsAndAnExclusiveEndBoundary(): void
	{
		$model = TemporalCompositeFixture::find_revision(array(1, 'a'), 100, array('child', 'children'));
		self::assertSame('current child', $model->child->title);
		self::assertCount(1, $model->children, 'The revision ending at this timestamp must not also be joined.');
		self::assertSame('current child', reset($model->children)->title);
		\Orm\Model::flush_cache(null);
		$current = TemporalCompositeFixture::find(array(1, 'a'), array('related' => array('children')));
		self::assertCount(1, $current->children);
		self::assertSame('current child', reset($current->children)->title);
	}

	public function testLazyTemporalRelationPreservesTimestampZero(): void
	{
		$model = TemporalCompositeFixture::find_revision(array(1, 'a'), 0);
		self::assertSame('old child', $model->child->title);
		self::assertSame('current child', TemporalRelatedFixture::find(10)->title);
	}

	public function testFailedNewSaveRestoresPrimaryKeyMode(): void
	{
		$model = TemporalCompositeFixture::forge(array('tenant' => 1, 'code' => null, 'title' => 'invalid'));
		try
		{
			$model->save();
			self::fail('The missing identity must fail the database constraint.');
		}
		catch (\Database_Exception $exception)
		{
			self::assertSame(array('tenant', 'code', 'started', 'ended'), TemporalCompositeFixture::primary_key());
		}
	}

	public function testTemporalQueryWritesToConfiguredWriteConnection(): void
	{
		$name = 'orm-temporal-writer-'.bin2hex(random_bytes(6));
		$writer = \Database_Connection::instance($name, array(
			'type' => 'pdo', 'connection' => array('dsn' => 'sqlite::memory:', 'username' => null, 'password' => null),
			'identifier' => '"', 'charset' => null, 'profiling' => false,
		));
		try
		{
			$writer->query(0, 'CREATE TABLE temporal_custom (record_key TEXT, temporal_start INTEGER, temporal_end INTEGER, title TEXT)', false);
			$writer->query(\DB::INSERT, "INSERT INTO temporal_custom VALUES ('custom', 100, 2147483647, 'writer')", false);
			TemporalCustomKeyFixture::useWriteConnection($name);
			self::assertTrue(TemporalCustomKeyFixture::query()->where('record_key', 'custom')->set('title', 'updated')->update());
			self::assertSame('updated', $writer->query(\DB::SELECT, 'SELECT title FROM temporal_custom', false)->get('title'));
			self::assertSame('current', TemporalCustomKeyFixture::find('custom')->title);
		}
		finally
		{
			$writer->disconnect();
		}
	}

	public function testTemporalDeleteCascadesAcrossSingularRelationsAndSkipsMissingRelations(): void
	{
		$model = TemporalCompositeFixture::find(array(1, 'a'));
		self::assertSame($model, $model->delete(true, true));
		self::assertNull(TemporalCompositeFixture::find(array(1, 'a')));
		self::assertNull(TemporalRelatedFixture::find(10));
		self::assertFalse($this->database->in_transaction());
		$without_child = TemporalCompositeFixture::find(array(1, 'b'));
		self::assertSame($without_child, $without_child->delete(true));
		self::assertFalse($without_child->frozen());
	}

	public function testTemporalDeleteFailureRollsBackAndRestoresModelGuards(): void
	{
		$model = TemporalDeleteFailureFixture::find(array(1, 'a'));
		$before = $model->persistenceState();
		try
		{
			$model->delete(false, true);
			self::fail('The after-delete observer must fail.');
		}
		catch (\TypeError $exception)
		{
			self::assertSame('delete observer failed', $exception->getMessage());
			self::assertFalse($this->database->in_transaction());
			self::assertFalse($model->frozen());
			self::assertSame($before, $model->persistenceState());
			self::assertSame(array('tenant', 'code', 'started', 'ended'), TemporalDeleteFailureFixture::primary_key());
			self::assertSame(2147483647, $this->database->query(\DB::SELECT, "SELECT ended FROM temporal_records WHERE tenant = 1 AND code = 'a' AND started = 100", false)->get('ended'));
		}
	}

	public function testTemporalSaveRollsBackTheArchiveWhenTheCurrentUpdateThrows(): void
	{
		$model = TemporalSaveFailureFixture::find(array(1, 'a'));
		$model->title = 'changed';
		$before = $model->persistenceState();
		try
		{
			$model->save(false, true);
			self::fail('The update observer must fail.');
		}
		catch (\TypeError $exception)
		{
			self::assertSame('update observer failed', $exception->getMessage());
			self::assertFalse($this->database->in_transaction());
			self::assertSame($before, $model->persistenceState());
			self::assertSame(array($model), array_values(TemporalSaveFailureFixture::cachedInstances()));
			self::assertSame(4, $this->database->query(\DB::SELECT, 'SELECT COUNT(*) AS total FROM temporal_records', false)->get('total'));
			self::assertSame('current', $this->database->query(\DB::SELECT, "SELECT title FROM temporal_records WHERE tenant = 1 AND code = 'a' AND ended = 2147483647", false)->get('title'));
		}
	}

	public function testTemporalSaveRollsBackTheArchiveWhenTheCurrentUpdateReturnsFalse(): void
	{
		$model = TemporalFalseUpdateFixture::find(array(1, 'a'));
		$model->title = 'changed';
		$before = $model->persistenceState();
		self::assertFalse($model->save(false, true));
		self::assertSame($before, $model->persistenceState());
		self::assertSame(array($model), array_values(TemporalFalseUpdateFixture::cachedInstances()));
		self::assertFalse($this->database->in_transaction());
		self::assertSame(4, $this->database->query(\DB::SELECT, 'SELECT COUNT(*) AS total FROM temporal_records', false)->get('total'));
	}

	public function testTemporalRollbackRestoresInputBeforeTheBeforeSaveObserverRuns(): void
	{
		$model = TemporalBeforeSaveMutationFixture::find(array(1, 'a'));
		$model->title = 'user input';
		$before = $model->persistenceState();
		self::assertFalse($model->save(false, true));
		self::assertSame($before, $model->persistenceState());
		self::assertSame('user input', $model->title);
	}

	public function testFailedTemporalInsertionRestoresNewObjectStateAfterOuterRollback(): void
	{
		$model = TemporalAfterInsertFailureFixture::forge(array('tenant' => 3, 'code' => 'new', 'title' => 'new row'));
		$model->tenant = 3;
		$model->code = 'new';
		$before = $model->persistenceState();
		try
		{
			$model->save(false, true);
			self::fail('The after-insert observer must fail.');
		}
		catch (\TypeError $exception)
		{
			self::assertSame('after insert failed', $exception->getMessage());
			self::assertSame($before, $model->persistenceState());
			self::assertTrue($model->is_new());
			self::assertSame(array(), TemporalAfterInsertFailureFixture::cachedInstances());
			self::assertSame(4, $this->database->query(\DB::SELECT, 'SELECT COUNT(*) AS total FROM temporal_records', false)->get('total'));
		}
	}

	public function testTemporalSaveCommitsArchiveAndCurrentTogetherInsideAnExistingTransaction(): void
	{
		$this->database->start_transaction();
		$model = TemporalCompositeFixture::find(array(1, 'a'));
		$model->title = 'changed';
		self::assertTrue($model->save(false, true));
		self::assertTrue($this->database->in_transaction(), 'The caller still owns the outer transaction.');
		self::assertSame(5, $this->database->query(\DB::SELECT, 'SELECT COUNT(*) AS total FROM temporal_records', false)->get('total'));
		self::assertSame('changed', $this->database->query(\DB::SELECT, "SELECT title FROM temporal_records WHERE tenant = 1 AND code = 'a' AND ended = 2147483647", false)->get('title'));
		$this->database->rollback_transaction();
		self::assertSame(4, $this->database->query(\DB::SELECT, 'SELECT COUNT(*) AS total FROM temporal_records', false)->get('total'));
	}

	public static function relationLoadingModes(): array
	{
		return array('not loaded' => array(false), 'prefetched' => array(true));
	}

	#[DataProvider('relationLoadingModes')]
	public function testTemporalDeleteDoesNotRecreateOrdinaryChildren(bool $prefetch): void
	{
		$this->database->query(\DB::INSERT, "INSERT INTO temporal_plain_children VALUES (10, 1, 'a', 'child')", false);
		$model = TemporalPlainParentFixture::find(array(1, 'a'));
		if ($prefetch)
		{
			self::assertCount(1, $model->plain_children);
		}
		self::assertSame($model, $model->delete(true, true));
		self::assertSame(0, $this->database->query(\DB::SELECT, 'SELECT COUNT(*) AS total FROM temporal_plain_children', false)->get('total'));
		self::assertNull(TemporalPlainParentFixture::find(array(1, 'a')));
		self::assertFalse($this->database->in_transaction());
	}

	public function testNontransactionalChildFailureKeepsTheInsertedTemporalParentIdentity(): void
	{
		$this->database->query(0, 'CREATE TRIGGER ignore_temporal_child BEFORE INSERT ON temporal_plain_children BEGIN SELECT RAISE(IGNORE); END', false);
		$model = TemporalPlainParentFixture::forge(array('title' => 'new parent'));
		$model->tenant = 3;
		$model->code = 'new';
		$model->plain_children[] = TemporalPlainChildFixture::forge(array('title' => 'ignored child'));
		self::assertFalse($model->save(true, false));
		self::assertFalse($model->is_new(), 'The parent was inserted before the child failed.');
		self::assertSame(3, $model->tenant);
		self::assertSame('new', $model->code);
		self::assertSame(1, $this->database->query(\DB::SELECT, "SELECT COUNT(*) AS total FROM temporal_records WHERE tenant = 3 AND code = 'new'", false)->get('total'));
		self::assertSame(array(), TemporalPlainParentFixture::cachedInstances());
	}
}

class TemporalCompositeFixture extends \Orm\Model_Temporal
{
	protected static $_connection = null;
	protected static $_write_connection = null;
	protected static $_table_name = 'temporal_records';
	protected static $_primary_key = array('tenant', 'code', 'started', 'ended');
	protected static $_properties = array('tenant', 'code', 'started', 'ended', 'title');
	protected static $_temporal = array('start_column' => 'started', 'end_column' => 'ended');
	protected static $_has_one = array('child' => array('model_to' => TemporalRelatedFixture::class, 'key_from' => array('tenant', 'code'), 'key_to' => array('tenant', 'parent_code'), 'cascade_save' => false));
	protected static $_has_many = array('children' => array('model_to' => TemporalRelatedFixture::class, 'key_from' => array('tenant', 'code'), 'key_to' => array('tenant', 'parent_code'), 'cascade_save' => false));
	public static function useConnection($name) { static::$_connection = $name; static::$_write_connection = $name; }
	public static function useWriteConnection($name) { static::$_write_connection = $name; }
	public function persistenceState() { return $this->capture_persistence_state()['values']; }
	public static function cachedInstances() { return static::$_cached_objects[static::class] ?? array(); }
}

class TemporalRelatedFixture extends \Orm\Model_Temporal
{
	protected static $_connection = null;
	protected static $_write_connection = null;
	protected static $_table_name = 'temporal_related';
	protected static $_properties = array('id', 'tenant', 'parent_code', 'temporal_start', 'temporal_end', 'title');
	public static function useConnection($name) { static::$_connection = $name; static::$_write_connection = $name; }
}

class TemporalCustomKeyFixture extends \Orm\Model_Temporal
{
	protected static $_connection = null;
	protected static $_write_connection = null;
	public static function useWriteConnection($name) { static::$_write_connection = $name; }
	protected static $_table_name = 'temporal_custom';
	protected static $_primary_key = array('record_key', 'temporal_start', 'temporal_end');
	protected static $_properties = array('record_key', 'temporal_start', 'temporal_end', 'title');
	public static function useConnection($name) { static::$_connection = $name; static::$_write_connection = $name; }
}

class TemporalDeleteFailureFixture extends TemporalCompositeFixture
{
	protected static $_has_one = array();
	protected static $_has_many = array();
	public function observe($event)
	{
		if ($event === 'after_delete') { throw new \TypeError('delete observer failed'); }
		return parent::observe($event);
	}
}

class TemporalSaveFailureFixture extends TemporalCompositeFixture
{
	protected static $_has_one = array();
	protected static $_has_many = array();
	public function observe($event)
	{
		if ($event === 'before_update') { throw new \TypeError('update observer failed'); }
		return parent::observe($event);
	}
}

class TemporalFalseUpdateFixture extends TemporalCompositeFixture
{
	protected static $_has_one = array();
	protected static $_has_many = array();
	public function update() { return false; }
}

class TemporalBeforeSaveMutationFixture extends TemporalFalseUpdateFixture
{
	protected static $_observers = array('Orm\\Observer_Self' => array('events' => array('before_save')));
	public function _event_before_save() { $this->title = 'observer mutation'; }
}

class TemporalAfterInsertFailureFixture extends TemporalCompositeFixture
{
	protected static $_has_one = array();
	protected static $_has_many = array();
	public function observe($event)
	{
		if ($event === 'after_insert') { throw new \TypeError('after insert failed'); }
		return parent::observe($event);
	}
}

class TemporalPlainParentFixture extends TemporalCompositeFixture
{
	protected static $_has_one = array();
	protected static $_has_many = array('plain_children' => array('model_to' => TemporalPlainChildFixture::class,
		'key_from' => array('tenant', 'code'), 'key_to' => array('parent_tenant', 'parent_code'),
		'cascade_save' => true, 'cascade_delete' => true));
}

class TemporalPlainChildFixture extends \Orm\Model
{
	protected static $_connection = null;
	protected static $_write_connection = null;
	protected static $_table_name = 'temporal_plain_children';
	protected static $_properties = array('id', 'parent_tenant', 'parent_code', 'title');
	public static function useConnection($name) { static::$_connection = $name; static::$_write_connection = $name; }
}
