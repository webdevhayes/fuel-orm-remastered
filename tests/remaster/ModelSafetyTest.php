<?php

use PHPUnit\Framework\TestCase;

final class ModelSafetyTest extends TestCase
{
	private Database_Connection $db;
	private string $connection;

	protected function setUp(): void
	{
		Orm\Model::flush_cache(null);
		SafetyChild::$failDelete = false;
		SafetyParent::$failSave = false;
		SafetyParent::$failDelete = false;
		SafetyWakeup::$calls = 0;
		$this->connection = 'orm-safety-'.bin2hex(random_bytes(6));
		$this->db = Database_Connection::instance($this->connection, array(
			'type' => 'pdo',
			'connection' => array('dsn' => 'sqlite::memory:'),
			'identifier' => '"',
			'charset' => null,
			'profiling' => false,
		));
		SafetyParent::set_connection($this->connection);
		SafetyChild::set_connection($this->connection);
		SafetyLog::set_connection($this->connection);
		foreach (array(
			'CREATE TABLE safety_parents (id INTEGER PRIMARY KEY, label TEXT)',
			'CREATE TABLE safety_children (parent_id INTEGER, language TEXT, name TEXT, PRIMARY KEY (parent_id, language))',
			'CREATE TABLE safety_logs (id INTEGER PRIMARY KEY, label TEXT)',
			"INSERT INTO safety_parents VALUES (1, 'parent')",
			"INSERT INTO safety_children VALUES (1, 'en', 'English')",
			"INSERT INTO safety_children VALUES (1, 'fr', 'French')",
		) as $sql)
		{
			$this->db->query(DB::UPDATE, $sql, false);
		}
	}

	protected function tearDown(): void
	{
		$this->db->in_transaction() and $this->db->rollback_transaction();
		$this->db->disconnect();
		Orm\Model::flush_cache(null);
	}

	private function countRows(string $table): int
	{
		return (int) $this->db->query(DB::SELECT, 'SELECT COUNT(*) AS total FROM '.$table, false)->get('total');
	}

	public function testCompositeKeyChildrenCascadeWithoutPrefetch(): void
	{
		SafetyParent::find(1)->delete();
		self::assertSame(0, $this->countRows('safety_parents'));
		self::assertSame(0, $this->countRows('safety_children'));
	}

	public function testDeleteFalseDoesNotOverrideIntoCascadingDeletion(): void
	{
		// Disabling cascade cannot safely detach this identifying relation. It
		// must fail and roll back rather than deleting the children anyway.
		try
		{
			SafetyParent::find(1)->delete(false, true);
			self::fail('Disabling cascade must not delete composite-key children.');
		}
		catch (FuelException $e)
		{
			self::assertStringContainsString('Primary key', $e->getMessage());
		}
		self::assertFalse($this->db->in_transaction());
		self::assertSame(1, $this->countRows('safety_parents'));
		self::assertSame(2, $this->countRows('safety_children'));
	}

	public function testDeleteTrueOverridesConfiguredNoCascade(): void
	{
		SafetyNoCascadeParent::set_connection($this->connection);
		SafetyNoCascadeParent::find(1)->delete(true, true);
		self::assertSame(0, $this->countRows('safety_parents'));
		self::assertSame(0, $this->countRows('safety_children'));
	}

	public function testThrowableDuringCascadeRollsBackAndUnfreezesParent(): void
	{
		$parent = SafetyParent::find(1);
		SafetyChild::$failDelete = true;
		try
		{
			$parent->delete(null, true);
			self::fail('Expected child deletion to fail.');
		}
		catch (TypeError $e)
		{
			self::assertSame('child deletion failed', $e->getMessage());
		}
		self::assertFalse($this->db->in_transaction());
		self::assertFalse($parent->frozen());
		self::assertSame(1, $this->countRows('safety_parents'));
		self::assertSame(2, $this->countRows('safety_children'));
	}

	public function testFalseDeleteRollsBackAndClosesTransaction(): void
	{
		SafetyParent::$failDelete = true;
		$parent = SafetyParent::find(1);
		self::assertFalse($parent->delete(null, true));
		self::assertFalse($this->db->in_transaction());
		self::assertSame(0, $this->countRows('safety_logs'));
		self::assertSame(1, $this->countRows('safety_parents'));
	}

	public function testFalseSaveRollsBackWithoutAfterSaveOrOriginalReset(): void
	{
		$parent = SafetyParent::find(1);
		$parent->label = 'changed';
		SafetyParent::$failSave = true;
		self::assertFalse($parent->save(null, true));
		self::assertFalse($this->db->in_transaction());
		self::assertTrue($parent->is_changed('label'));
		self::assertSame(0, $this->countRows('safety_logs'));
	}

	public function testExceptionDuringRelationSaveDoesNotLeaveModelFrozen(): void
	{
		$parent = SafetyParent::find(1);
		$parent->children = array(new stdClass());
		try
		{
			$parent->save(null, true);
			self::fail('Invalid relation must fail.');
		}
		catch (FuelException $e)
		{
			self::assertStringContainsString('Invalid Model', $e->getMessage());
		}
		self::assertFalse($parent->frozen());
		self::assertFalse($this->db->in_transaction());
	}

	public function testEavArraysRoundTrip(): void
	{
		$parent = $this->eavParent(array('theme' => 'blue', 'nested' => array(1, 2)));
		self::assertSame(array('theme' => 'blue', 'nested' => array(1, 2)), $parent->payload);
	}

	public function testEavBlocksObjectConstructionByDefault(): void
	{
		$parent = $this->eavParent(new SafetyWakeup());
		self::assertInstanceOf(__PHP_Incomplete_Class::class, $parent->payload);
		self::assertSame(0, SafetyWakeup::$calls);
	}

	public function testEavBlocksObjectsNestedInArrays(): void
	{
		$parent = $this->eavParent(array('nested' => new SafetyWakeup()));
		self::assertInstanceOf(__PHP_Incomplete_Class::class, $parent->payload['nested']);
		self::assertSame(0, SafetyWakeup::$calls);
	}

	public function testEavCanExplicitlyAllowTrustedValueClass(): void
	{
		$parent = $this->eavParent(new SafetyWakeup(), SafetyTrustedEavParent::class);
		self::assertInstanceOf(SafetyWakeup::class, $parent->payload);
		self::assertSame(1, SafetyWakeup::$calls);
	}

	private function eavParent($value, string $class = SafetyEavParent::class): Orm\Model
	{
		return $class::forge(array('id' => 1, 'attributes' => array(array(
			'id' => 10, 'parent_id' => 1, 'attribute' => 'payload', 'value' => serialize($value),
		))), false, null, false);
	}
}

class SafetyParent extends Orm\Model
{
	protected static $_connection;
	protected static $_table_name = 'safety_parents';
	protected static $_properties = array('id', 'label');
	protected static $_has_many = array('children' => array('model_to' => 'SafetyChild', 'key_from' => 'id', 'key_to' => 'parent_id', 'cascade_delete' => true));
	public static bool $failSave = false;
	public static bool $failDelete = false;
	protected function update()
	{
		if (self::$failSave)
		{
			SafetyLog::forge(array('label' => 'must roll back'))->save();
			return false;
		}
		return parent::update();
	}
	protected function delete_self()
	{
		if (self::$failDelete)
		{
			SafetyLog::forge(array('label' => 'must roll back'))->save();
			return false;
		}
		return parent::delete_self();
	}
}

class SafetyNoCascadeParent extends SafetyParent
{
	protected static $_has_many = array('children' => array('model_to' => 'SafetyChild', 'key_from' => 'id', 'key_to' => 'parent_id', 'cascade_delete' => false));
}

class SafetyChild extends Orm\Model
{
	protected static $_connection;
	protected static $_table_name = 'safety_children';
	protected static $_primary_key = array('parent_id', 'language');
	protected static $_properties = array('parent_id', 'language', 'name');
	public static bool $failDelete = false;
	protected function delete_self()
	{
		if (self::$failDelete)
		{
			throw new TypeError('child deletion failed');
		}
		return parent::delete_self();
	}
}

class SafetyLog extends Orm\Model
{
	protected static $_connection;
	protected static $_table_name = 'safety_logs';
	protected static $_properties = array('id', 'label');
}

class SafetyEavParent extends Orm\Model
{
	protected static $_properties = array('id');
	protected static $_eav = array('attributes');
	protected static $_has_many = array('attributes' => array('model_to' => 'SafetyEavAttribute', 'key_from' => 'id', 'key_to' => 'parent_id'));
}

class SafetyTrustedEavParent extends SafetyEavParent
{
	protected static $_eav = array('attributes' => array('unserialize_allowed_classes' => array('SafetyWakeup')));
}

class SafetyEavAttribute extends Orm\Model
{
	protected static $_properties = array('id', 'parent_id', 'attribute', 'value');
}

class SafetyWakeup
{
	public static int $calls = 0;
	public function __wakeup(): void { self::$calls++; }
}
