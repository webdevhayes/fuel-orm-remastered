<?php

use PHPUnit\Framework\TestCase;

final class PersistenceStateTest extends TestCase
{
	private Database_Connection $db;

	protected function setUp(): void
	{
		Orm\Model::flush_cache(null);
		PersistenceStateRecord::$failUpdate = false;
		PersistenceStateRecord::$throwUpdate = false;
		PersistenceStateRecord::$throwAfterSave = false;
		PersistenceStateRecord::$throwAfterDelete = false;
		PersistenceStateRecord::$clearRelations = false;
		PersistenceStateRecord::$afterInserts = 0;
		PersistenceStateRecord::$afterSaves = 0;
		$connection = 'persistence-state-'.bin2hex(random_bytes(6));
		$this->db = Database_Connection::instance($connection, array(
			'type' => 'pdo',
			'connection' => array('dsn' => 'sqlite::memory:'),
			'identifier' => '"',
			'charset' => null,
			'profiling' => false,
		));
		PersistenceStateRecord::set_connection($connection);
		PersistenceStateChild::set_connection($connection);
		$this->db->query(DB::UPDATE, 'CREATE TABLE persistence_records (id INTEGER PRIMARY KEY, payload TEXT)', false);
		$this->db->query(DB::UPDATE, 'CREATE TABLE persistence_children (id INTEGER PRIMARY KEY, parent_id INTEGER)', false);
		$this->db->query(DB::UPDATE, "INSERT INTO persistence_records VALUES (1, 'a:1:{s:5:\"value\";s:3:\"old\";}')", false);
	}

	protected function tearDown(): void
	{
		$this->db->in_transaction() and $this->db->rollback_transaction();
		$this->db->disconnect();
		Orm\Model::flush_cache(null);
	}

	public function testFalseUpdatePreservesTypedValuesForARetry(): void
	{
		$model = PersistenceStateRecord::find(1);
		$model->payload = array('value' => 'changed');
		$state = $model->persistenceState();
		PersistenceStateRecord::$failUpdate = true;

		self::assertFalse($model->save(null, true));
		self::assertSame($state, $model->persistenceState());
		self::assertSame(0, PersistenceStateRecord::$afterSaves);
		self::assertSame($model, PersistenceStateRecord::cached_object(1));
		self::assertFalse($model->frozen());
		self::assertFalse($this->db->in_transaction());

		PersistenceStateRecord::$failUpdate = false;
		self::assertTrue($model->save(null, true));
		self::assertSame(array('value' => 'changed'), $model->payload);
		self::assertSame(array('value' => 'changed'), unserialize($this->db->query(DB::SELECT, 'SELECT payload FROM persistence_records WHERE id = 1', false)->get('payload'), array('allowed_classes' => false)));
	}

	public function testThrowableRestoresTypedValuesWithoutSuccessObservers(): void
	{
		$model = PersistenceStateRecord::find(1);
		$model->payload = array('value' => 'changed');
		$state = $model->persistenceState();
		PersistenceStateRecord::$throwUpdate = true;
		try
		{
			$model->save(null, true);
			self::fail('Expected the update to fail.');
		}
		catch (TypeError $e)
		{
			self::assertSame('update failed', $e->getMessage());
		}
		self::assertSame($state, $model->persistenceState());
		self::assertSame(0, PersistenceStateRecord::$afterSaves);
		self::assertFalse($model->frozen());
		self::assertFalse($this->db->in_transaction());
	}

	public function testFalseUpdateWithoutATransactionAlsoPreservesTypedInput(): void
	{
		$model = PersistenceStateRecord::find(1);
		$model->payload = array('value' => 'changed');
		PersistenceStateRecord::$failUpdate = true;

		self::assertFalse($model->save());
		self::assertSame(array('value' => 'changed'), $model->payload);
		self::assertSame($model, PersistenceStateRecord::cached_object(1));
	}

	public function testFalseInsertLeavesANewObjectAndDoesNotRunInsertObservers(): void
	{
		$this->db->query(DB::UPDATE, 'CREATE TRIGGER ignore_insert BEFORE INSERT ON persistence_records BEGIN SELECT RAISE(IGNORE); END', false);
		$model = new PersistenceStateRecord(array('payload' => array('value' => 'new')));
		$state = $model->persistenceState();

		self::assertFalse($model->save(null, true));
		self::assertSame(0, PersistenceStateRecord::$afterInserts);
		self::assertSame(0, PersistenceStateRecord::$afterSaves);
		self::assertSame($state, $model->persistenceState());
		self::assertTrue($model->is_new());
		self::assertFalse(PersistenceStateRecord::cached_object(array('id' => null)));
		self::assertFalse($this->db->in_transaction());
	}

	public function testNewModelHasNoCacheIdentityUntilItsInsertSucceeds(): void
	{
		$existing = PersistenceStateRecord::find(1);
		$model = PersistenceStateRecord::forge(array('payload' => array('value' => 'new')));
		self::assertFalse(PersistenceStateRecord::cached_object(array('id' => null)));
		self::assertTrue($model->save());
		self::assertSame(2, (int) $model->id);
		self::assertSame($model, PersistenceStateRecord::cached_object($model->id));
		self::assertSame($existing, PersistenceStateRecord::cached_object(1));
	}

	public function testFailedSaveRestoresRelationMembershipAndPendingResetState(): void
	{
		$this->db->query(DB::UPDATE, 'INSERT INTO persistence_children VALUES (10, 1)', false);
		$model = PersistenceStateRecord::find(1);
		$children = $model->children;
		$model->marker = 'before save';
		$state = $model->persistenceState();
		PersistenceStateRecord::$clearRelations = true;
		PersistenceStateRecord::$failUpdate = true;

		self::assertFalse($model->save(null, true));
		self::assertSame($state, $model->persistenceState());
		self::assertSame($children, $model->children);
		self::assertSame('before save', $model->marker);
	}

	public function testAfterSaveFailureRestoresNewStateAndRemovesInsertedCacheEntry(): void
	{
		$model = new PersistenceStateRecord(array('payload' => array('value' => 'new')));
		$state = $model->persistenceState();
		PersistenceStateRecord::$throwAfterSave = true;
		try
		{
			$model->save(null, true);
			self::fail('Expected the after-save observer to fail.');
		}
		catch (TypeError $e)
		{
			self::assertSame('after save failed', $e->getMessage());
		}
		self::assertSame($state, $model->persistenceState());
		self::assertFalse(PersistenceStateRecord::cached_object(2));
		self::assertTrue($model->is_new());
		self::assertFalse($this->db->in_transaction());
		self::assertSame(1, (int) $this->db->query(DB::SELECT, 'SELECT COUNT(*) AS total FROM persistence_records', false)->get('total'));
	}

	public function testAfterDeleteFailureRestoresTheExistingModelAndCacheEntry(): void
	{
		$model = PersistenceStateRecord::find(1);
		$state = $model->persistenceState();
		PersistenceStateRecord::$throwAfterDelete = true;
		try
		{
			$model->delete(null, true);
			self::fail('Expected the after-delete observer to fail.');
		}
		catch (TypeError $e)
		{
			self::assertSame('after delete failed', $e->getMessage());
		}
		self::assertSame($state, $model->persistenceState());
		self::assertSame($model, PersistenceStateRecord::cached_object(1));
		self::assertFalse($model->is_new());
		self::assertFalse($this->db->in_transaction());
		self::assertSame(1, (int) $this->db->query(DB::SELECT, 'SELECT COUNT(*) AS total FROM persistence_records', false)->get('total'));
	}

	public function testNonTransactionalAfterSaveFailureDoesNotTurnAnInsertedRowBackIntoANewObject(): void
	{
		$model = new PersistenceStateRecord(array('payload' => array('value' => 'new')));
		PersistenceStateRecord::$throwAfterSave = true;
		try
		{
			$model->save();
			self::fail('Expected the after-save observer to fail.');
		}
		catch (TypeError $e)
		{
			self::assertSame('after save failed', $e->getMessage());
		}
		self::assertFalse($model->is_new());
		self::assertSame('2', $model->id);
		self::assertFalse(PersistenceStateRecord::cached_object(2));
		PersistenceStateRecord::$throwAfterSave = false;
		self::assertTrue($model->save());
		self::assertSame(2, (int) $this->db->query(DB::SELECT, 'SELECT COUNT(*) AS total FROM persistence_records', false)->get('total'));
	}
}

class PersistenceStateRecord extends Orm\Model
{
	protected static $_connection;
	protected static $_table_name = 'persistence_records';
	protected static $_properties = array('id', 'payload' => array('data_type' => 'serialize'));
	protected static $_has_many = array('children' => array('model_to' => 'PersistenceStateChild', 'key_from' => 'id', 'key_to' => 'parent_id'));
	protected static $_observers = array(
		'Orm\\Observer_Typing' => array('events' => array('before_save', 'after_save', 'after_load')),
		'Orm\\Observer_Self' => array('events' => array('before_save', 'after_insert', 'after_save', 'after_delete')),
	);
	public static bool $failUpdate = false;
	public static bool $throwUpdate = false;
	public static bool $throwAfterSave = false;
	public static bool $throwAfterDelete = false;
	public static bool $clearRelations = false;
	public static int $afterInserts = 0;
	public static int $afterSaves = 0;

	public function persistenceState(): array
	{
		return array($this->_data, $this->_original, $this->_is_new, $this->_data_relations, $this->_original_relations, $this->_reset_relations, $this->_custom_data);
	}

	protected function update()
	{
		if (self::$throwUpdate) { throw new TypeError('update failed'); }
		return self::$failUpdate ? false : parent::update();
	}

	public function _event_before_save(): void
	{
		if (self::$clearRelations)
		{
			$this->children = array();
			$this->marker = 'during save';
		}
	}

	public function _event_after_insert(): void { self::$afterInserts++; }
	public function _event_after_save(): void
	{
		self::$afterSaves++;
		if (self::$throwAfterSave) { throw new TypeError('after save failed'); }
	}
	public function _event_after_delete(): void
	{
		if (self::$throwAfterDelete) { throw new TypeError('after delete failed'); }
	}
}

class PersistenceStateChild extends Orm\Model
{
	protected static $_connection;
	protected static $_table_name = 'persistence_children';
	protected static $_properties = array('id', 'parent_id');
}
