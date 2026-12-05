<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CascadeFailureTest extends TestCase
{
	private Database_Connection $db;

	protected function setUp(): void
	{
		Orm\Model::flush_cache(null);
		CascadeFailureChild::$failUpdate = false;
		$connection = 'cascade-failure-'.bin2hex(random_bytes(6));
		$this->db = Database_Connection::instance($connection, array(
			'type' => 'pdo', 'connection' => array('dsn' => 'sqlite::memory:'),
			'identifier' => '"', 'charset' => null, 'profiling' => false,
		));
		CascadeFailureParent::set_connection($connection);
		CascadeFailureChild::set_connection($connection);
		foreach (array(
			'CREATE TABLE cascade_parents (id INTEGER PRIMARY KEY, child_id INTEGER, payload TEXT)',
			'CREATE TABLE cascade_children (id INTEGER PRIMARY KEY, parent_id INTEGER, payload TEXT)',
			'CREATE TABLE cascade_links (parent_id INTEGER, child_id INTEGER, PRIMARY KEY (parent_id, child_id))',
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

	public static function relationCases(): array
	{
		return array(
			'has-many' => array(CascadeFailureManyParent::class, 'children', false),
			'has-one' => array(CascadeFailureOneParent::class, 'child', true),
			'belongs-to' => array(CascadeFailureBelongsParent::class, 'child', true),
			'many-many' => array(CascadeFailureManyManyParent::class, 'children', false),
		);
	}

	private function countRows(string $table): int
	{
		return (int) $this->db->query(DB::SELECT, 'SELECT COUNT(*) AS total FROM '.$table, false)->get('total');
	}

	private function seed(): void
	{
		$this->db->query(DB::UPDATE, 'INSERT INTO cascade_parents VALUES (1, 10, '.$this->db->quote(serialize(array('value' => 'parent'))).')', false);
		$this->db->query(DB::UPDATE, "INSERT INTO cascade_children VALUES (10, 1, 'child')", false);
		$this->db->query(DB::UPDATE, 'INSERT INTO cascade_links VALUES (1, 10)', false);
	}

	#[DataProvider('relationCases')]
	public function testIgnoredChildInsertReturnsFalseAndRollsBackTheParent(string $class, string $relation, bool $singular): void
	{
		$this->db->query(DB::UPDATE, 'CREATE TRIGGER ignore_child_insert BEFORE INSERT ON cascade_children BEGIN SELECT RAISE(IGNORE); END', false);
		$parent = new $class(array('payload' => array('value' => 'parent')));
		$child = new CascadeFailureChild(array('payload' => 'child'));
		$parent->{$relation} = $singular ? $child : array($child);

		self::assertFalse($parent->save(null, true));
		self::assertSame(0, $this->countRows('cascade_parents'));
		self::assertSame(0, $this->countRows('cascade_children'));
		self::assertSame(0, $this->countRows('cascade_links'));
		self::assertSame(array('value' => 'parent'), $parent->payload);
		self::assertTrue($parent->is_new());
		self::assertTrue($child->is_new());
		self::assertFalse($parent->frozen());
		self::assertFalse($this->db->in_transaction());
	}

	#[DataProvider('relationCases')]
	public function testIgnoredChildDeleteReturnsFalseAndRollsBackTheParent(string $class, string $relation, bool $singular): void
	{
		$this->seed();
		$this->db->query(DB::UPDATE, 'CREATE TRIGGER ignore_child_delete BEFORE DELETE ON cascade_children BEGIN SELECT RAISE(IGNORE); END', false);
		$parent = $class::find(1);
		$parent->get($relation);

		self::assertFalse($parent->delete(null, true));
		self::assertSame(1, $this->countRows('cascade_parents'));
		self::assertSame(1, $this->countRows('cascade_children'));
		self::assertSame(1, $this->countRows('cascade_links'));
		self::assertSame(1, $parent->id);
		self::assertFalse($parent->is_new());
		self::assertFalse($parent->frozen());
		self::assertFalse($this->db->in_transaction());
	}

	#[DataProvider('relationCases')]
	public function testExplicitChildUpdateFailureRollsBackTheParent(string $class, string $relation, bool $singular): void
	{
		$this->seed();
		$parent = $class::find(1);
		$children = $parent->{$relation};
		$child = $singular ? $children : reset($children);
		$child->payload = 'changed child';
		$parent->payload = array('value' => 'changed parent');
		CascadeFailureChild::$failUpdate = true;

		self::assertFalse($parent->save(null, true));
		self::assertSame(array('value' => 'changed parent'), $parent->payload);
		self::assertSame(serialize(array('value' => 'parent')), $this->db->query(DB::SELECT, 'SELECT payload FROM cascade_parents WHERE id = 1', false)->get('payload'));
		self::assertSame('child', $this->db->query(DB::SELECT, 'SELECT payload FROM cascade_children WHERE id = 10', false)->get('payload'));
		self::assertFalse($parent->frozen());
		self::assertFalse($this->db->in_transaction());
	}

	public function testIgnoredJunctionInsertRollsBackTheWholeSave(): void
	{
		$this->db->query(DB::UPDATE, 'CREATE TRIGGER ignore_link_insert BEFORE INSERT ON cascade_links BEGIN SELECT RAISE(IGNORE); END', false);
		$parent = new CascadeFailureManyManyParent(array('payload' => array('value' => 'parent')));
		$parent->children = array(new CascadeFailureChild(array('payload' => 'child')));

		self::assertFalse($parent->save(null, true));
		self::assertSame(0, $this->countRows('cascade_parents'));
		self::assertSame(0, $this->countRows('cascade_children'));
		self::assertSame(0, $this->countRows('cascade_links'));
		self::assertTrue($parent->is_new());
		self::assertFalse($this->db->in_transaction());
	}

	public function testNonTransactionalChildFailureRetainsTheAlreadyInsertedParentIdentity(): void
	{
		$this->db->query(DB::UPDATE, 'CREATE TRIGGER ignore_child_insert BEFORE INSERT ON cascade_children BEGIN SELECT RAISE(IGNORE); END', false);
		$parent = new CascadeFailureManyParent(array('payload' => array('value' => 'parent')));
		$parent->children = array(new CascadeFailureChild(array('payload' => 'child')));

		self::assertFalse($parent->save());
		self::assertFalse($parent->is_new());
		self::assertSame('1', $parent->id);
		self::assertSame(1, $this->countRows('cascade_parents'));
		self::assertSame(0, $this->countRows('cascade_children'));
		self::assertFalse(CascadeFailureManyParent::cached_object(1));
	}

	public function testManyManyCascadeDeletesChildrenBeforeTheyBecomeUnreachable(): void
	{
		$this->seed();
		self::assertInstanceOf(CascadeFailureManyManyParent::class, CascadeFailureManyManyParent::find(1)->delete(null, true));
		self::assertSame(0, $this->countRows('cascade_parents'));
		self::assertSame(0, $this->countRows('cascade_children'));
		self::assertSame(0, $this->countRows('cascade_links'));
	}

	public function testManyManyCascadeReloadsAPartiallyEagerLoadedRelation(): void
	{
		$this->seed();
		$this->db->query(DB::UPDATE, "INSERT INTO cascade_children VALUES (11, 1, 'second child')", false);
		$this->db->query(DB::UPDATE, 'INSERT INTO cascade_links VALUES (1, 11)', false);
		$parent = CascadeFailureManyManyParent::query()
			->related('children', array('where' => array(array('id', 10))))
			->get_one();
		self::assertCount(1, $parent->children);

		self::assertInstanceOf(CascadeFailureManyManyParent::class, $parent->delete(null, true));
		self::assertSame(0, $this->countRows('cascade_parents'));
		self::assertSame(0, $this->countRows('cascade_children'));
		self::assertSame(0, $this->countRows('cascade_links'));
	}

	public function testManyManyCascadeKeepsTargetsWhenTheDatabaseDeletesJunctionRowsWithTheParent(): void
	{
		$this->db->query(DB::UPDATE, 'PRAGMA foreign_keys = ON', false);
		$this->db->query(DB::UPDATE, 'DROP TABLE cascade_links', false);
		$this->db->query(DB::UPDATE, 'CREATE TABLE cascade_links (parent_id INTEGER REFERENCES cascade_parents(id) ON DELETE CASCADE, child_id INTEGER, PRIMARY KEY (parent_id, child_id))', false);
		$this->seed();
		$parent = CascadeFailureManyManyParent::find(1);

		self::assertInstanceOf(CascadeFailureManyManyParent::class, $parent->delete(null, true));
		self::assertSame(0, $this->countRows('cascade_parents'));
		self::assertSame(0, $this->countRows('cascade_children'));
		self::assertSame(0, $this->countRows('cascade_links'));
	}

	public function testBidirectionalSaveAndDeleteKeepFrozenCycleGuardsAsNoOps(): void
	{
		$parent = new CascadeFailureCycleParent(array('payload' => array('value' => 'parent')));
		$child = new CascadeFailureCycleChild(array('payload' => 'child'));
		$parent->children = array($child);
		$child->parent = $parent;

		self::assertTrue($parent->save(null, true));
		self::assertSame(1, $this->countRows('cascade_parents'));
		self::assertSame(1, $this->countRows('cascade_children'));
		self::assertSame($parent->id, $child->parent_id);
		self::assertInstanceOf(CascadeFailureCycleParent::class, $parent->delete(null, true));
		self::assertSame(0, $this->countRows('cascade_parents'));
		self::assertSame(0, $this->countRows('cascade_children'));
		self::assertFalse($this->db->in_transaction());
	}
}

class CascadeFailureParent extends Orm\Model
{
	protected static $_connection;
	protected static $_write_connection;
	protected static $_table_name = 'cascade_parents';
	protected static $_properties = array('id', 'child_id', 'payload' => array('data_type' => 'serialize'));
	protected static $_observers = array('Orm\\Observer_Typing' => array('events' => array('before_save', 'after_save', 'after_load')));
}

class CascadeFailureManyParent extends CascadeFailureParent
{
	protected static $_has_many = array('children' => array('model_to' => 'CascadeFailureChild', 'key_from' => 'id', 'key_to' => 'parent_id', 'cascade_save' => true, 'cascade_delete' => true));
}

class CascadeFailureOneParent extends CascadeFailureParent
{
	protected static $_has_one = array('child' => array('model_to' => 'CascadeFailureChild', 'key_from' => 'id', 'key_to' => 'parent_id', 'cascade_save' => true, 'cascade_delete' => true));
}

class CascadeFailureBelongsParent extends CascadeFailureParent
{
	protected static $_belongs_to = array('child' => array('model_to' => 'CascadeFailureChild', 'key_from' => 'child_id', 'key_to' => 'id', 'cascade_save' => true, 'cascade_delete' => true));
}

class CascadeFailureManyManyParent extends CascadeFailureParent
{
	protected static $_many_many = array('children' => array('model_to' => 'CascadeFailureChild', 'key_from' => 'id', 'key_to' => 'id', 'table_through' => 'cascade_links', 'key_through_from' => 'parent_id', 'key_through_to' => 'child_id', 'cascade_save' => true, 'cascade_delete' => true));
}

class CascadeFailureChild extends Orm\Model
{
	protected static $_connection;
	protected static $_write_connection;
	protected static $_table_name = 'cascade_children';
	protected static $_properties = array('id', 'parent_id', 'payload');
	public static bool $failUpdate = false;
	protected function update() { return self::$failUpdate ? false : parent::update(); }
}

class CascadeFailureCycleParent extends CascadeFailureParent
{
	protected static $_has_many = array('children' => array('model_to' => 'CascadeFailureCycleChild', 'key_from' => 'id', 'key_to' => 'parent_id', 'cascade_save' => true, 'cascade_delete' => true));
}

class CascadeFailureCycleChild extends CascadeFailureChild
{
	protected static $_belongs_to = array('parent' => array('model_to' => 'CascadeFailureCycleParent', 'key_from' => 'parent_id', 'key_to' => 'id', 'cascade_save' => true, 'cascade_delete' => true));
}
