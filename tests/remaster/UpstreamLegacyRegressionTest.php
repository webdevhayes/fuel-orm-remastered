<?php

use PHPUnit\Framework\TestCase;

/** Regression guards for old upstream reports already working on PHP 8.4. */
final class UpstreamLegacyRegressionTest extends TestCase
{
	private Database_Connection $db;

	protected function setUp(): void
	{
		Orm\Model::flush_cache(null);
		$connection = 'orm-upstream-legacy-'.bin2hex(random_bytes(6));
		$this->db = Database_Connection::instance($connection, array(
			'type' => 'pdo',
			'connection' => array('dsn' => 'sqlite::memory:'),
			'identifier' => '"',
			'charset' => null,
			'profiling' => false,
		));
		foreach (array(LegacyCascadeParent::class, LegacyCascadeChild::class, LegacyCompoundParent::class,
			LegacyCompoundChild::class, LegacySoftParent::class, LegacySoftChild::class,
			LegacyTreeNode::class, LegacyTreeAttribute::class) as $model)
		{
			$model::set_connection($connection);
		}
		LegacySoftParent::enable_filter();
		LegacySoftChild::enable_filter();
		foreach (array(
			'CREATE TABLE legacy_parents (id INTEGER PRIMARY KEY, title TEXT)',
			'CREATE TABLE legacy_children (id INTEGER PRIMARY KEY, parent_id INTEGER, title TEXT)',
			'CREATE TABLE legacy_compound_children (parent_id INTEGER, language TEXT, title TEXT, PRIMARY KEY(parent_id, language))',
			'CREATE TABLE legacy_soft_parents (id INTEGER PRIMARY KEY, name TEXT, deleted_at INTEGER)',
			'CREATE TABLE legacy_soft_children (id INTEGER PRIMARY KEY, parent_id INTEGER NOT NULL, name TEXT, deleted_at INTEGER)',
			'CREATE TABLE legacy_tree_nodes (id INTEGER PRIMARY KEY, left_id INTEGER, right_id INTEGER, title TEXT)',
			'CREATE TABLE legacy_tree_attributes (id INTEGER PRIMARY KEY, node_id INTEGER, attribute TEXT, value TEXT)',
		) as $sql)
		{
			$this->db->query(DB::UPDATE, $sql, false);
		}
	}

	protected function tearDown(): void
	{
		$this->db->disconnect();
		Orm\Model::flush_cache(null);
	}

	/** fuel/orm#414: a zero-indexed child list must be re-keyed after insertion. */
	public function testCascadeSaveRekeysEveryNewChildIncludingFirst(): void
	{
		$parent = LegacyCascadeParent::forge(array('title' => 'parent'));
		$parent->children = array();
		foreach (array('first', 'second', 'third') as $title)
		{
			$parent->children[] = LegacyCascadeChild::forge(array('title' => $title));
		}
		self::assertTrue($parent->save());
		self::assertSame(array(1, 2, 3), array_keys($parent->children));
		self::assertSame(array('first', 'second', 'third'), array_map(
			static fn ($child) => $child->title, array_values($parent->children)));
		foreach ($parent->children as $key => $child)
		{
			self::assertSame($child->implode_pk($child), (string) $key);
			self::assertSame($parent->id, $child->parent_id);
		}
		self::assertSame(3, (int) $this->db->query(DB::SELECT, 'SELECT COUNT(*) AS total FROM legacy_children', false)->get('total'));
	}

	/** Compound keys reproduce the historical 0 versus nonnumeric-string comparison. */
	public function testCascadeSaveRekeysFirstChildWithCompoundPrimaryKey(): void
	{
		$parent = LegacyCompoundParent::forge(array('title' => 'parent'));
		$parent->children = array();
		foreach (array('en', 'fr', 'de') as $language)
		{
			$parent->children[] = LegacyCompoundChild::forge(array('language' => $language, 'title' => $language));
		}
		self::assertTrue($parent->save());
		self::assertSame(array('[1][en]', '[1][fr]', '[1][de]'), array_keys($parent->children));
		foreach ($parent->children as $key => $child)
		{
			self::assertSame($child->implode_pk($child), $key);
			self::assertSame($parent->id, $child->parent_id);
		}
		self::assertSame(3, (int) $this->db->query(DB::SELECT, 'SELECT COUNT(*) AS total FROM legacy_compound_children', false)->get('total'));
	}

	/** fuel/orm#278 and its linked gist: reading belongs_to must not alter deletion. */
	public function testSoftDeletingChildHasSameForeignKeyWithOrWithoutLoadedParent(): void
	{
		$this->db->query(DB::INSERT, "INSERT INTO legacy_soft_parents VALUES (1, 'parent', NULL)", false);
		$this->db->query(DB::INSERT, "INSERT INTO legacy_soft_children VALUES (1, 1, 'unloaded', NULL), (2, 1, 'loaded', NULL)", false);
		$unloaded = LegacySoftChild::find(1);
		self::assertFalse($unloaded->is_fetched('parent'));
		self::assertNotFalse($unloaded->delete());
		Orm\Model::flush_cache(null);
		$loaded = LegacySoftChild::find(2);
		self::assertSame('parent', $loaded->parent->name);
		self::assertTrue($loaded->is_fetched('parent'));
		self::assertNotFalse($loaded->delete());
		$rows = $this->db->query(DB::SELECT,
			'SELECT id, parent_id, deleted_at FROM legacy_soft_children ORDER BY id', false)->as_array();
		self::assertCount(2, $rows);
		self::assertSame(1, $rows[0]['parent_id']);
		self::assertSame($rows[0]['parent_id'], $rows[1]['parent_id']);
		self::assertNotNull($rows[0]['deleted_at']);
		self::assertNotNull($rows[1]['deleted_at']);
		self::assertSame('parent', LegacySoftParent::find(1)->name);
	}

	/** fuel/orm#300: object tree construction must coexist with an EAV container. */
	public function testNestedSetObjectTreeWithEavRetainsChildrenAndPaths(): void
	{
		$this->db->query(DB::INSERT, "INSERT INTO legacy_tree_nodes VALUES
			(1, 1, 8, 'root'), (2, 2, 5, 'branch'), (3, 3, 4, 'leaf'), (4, 6, 7, 'sibling')", false);
		$this->db->query(DB::INSERT, "INSERT INTO legacy_tree_attributes VALUES
			(1, 1, 'theme', 'root-theme'), (2, 2, 'theme', 'branch-theme'),
			(3, 3, 'theme', 'leaf-theme'), (4, 4, 'theme', 'sibling-theme')", false);
		$root = LegacyTreeNode::find(1);
		self::assertSame('root-theme', $root->theme);
		$tree = $root->dump_tree(true);
		self::assertSame($root, $tree);
		self::assertSame(array(2, 4), array_keys($tree->children));
		self::assertInstanceOf(LegacyTreeNode::class, $tree->children[2]);
		self::assertSame(array(3), array_keys($tree->children[2]->children));
		self::assertSame(array(), $tree->children[2]->children[3]->children);
		self::assertSame(array(), $tree->children[4]->children);
		self::assertSame('/', $tree->path);
		self::assertSame('/branch', $tree->children[2]->path);
		self::assertSame('/branch/leaf', $tree->children[2]->children[3]->path);
		self::assertSame('/sibling', $tree->children[4]->path);
		self::assertSame('branch-theme', $tree->children[2]->theme);
		self::assertSame('leaf-theme', $tree->children[2]->children[3]->theme);
		self::assertSame(4, (int) $this->db->query(DB::SELECT,
			'SELECT COUNT(*) AS total FROM legacy_tree_attributes', false)->get('total'));
	}
}

class LegacyCascadeParent extends Orm\Model
{
	protected static $_table_name = 'legacy_parents';
	protected static $_properties = array('id' => array('data_type' => 'int'), 'title');
	protected static $_has_many = array('children' => array(
		'model_to' => LegacyCascadeChild::class, 'key_from' => 'id', 'key_to' => 'parent_id', 'cascade_save' => true,
	));
}

class LegacyCascadeChild extends Orm\Model
{
	protected static $_table_name = 'legacy_children';
	protected static $_properties = array('id' => array('data_type' => 'int'), 'parent_id', 'title');
}

class LegacyCompoundParent extends LegacyCascadeParent
{
	protected static $_has_many = array('children' => array(
		'model_to' => LegacyCompoundChild::class, 'key_from' => 'id', 'key_to' => 'parent_id', 'cascade_save' => true,
	));
}

class LegacyCompoundChild extends Orm\Model
{
	protected static $block_set_pks = false;
	protected static $_table_name = 'legacy_compound_children';
	protected static $_primary_key = array('parent_id', 'language');
	protected static $_properties = array('parent_id', 'language', 'title');
}

class LegacySoftParent extends Orm\Model_Soft
{
	protected static $_table_name = 'legacy_soft_parents';
	protected static $_properties = array('id' => array('data_type' => 'int'), 'name', 'deleted_at');
	protected static $_has_many = array('children' => array(
		'model_to' => LegacySoftChild::class, 'key_from' => 'id', 'key_to' => 'parent_id',
	));
}

class LegacySoftChild extends Orm\Model_Soft
{
	protected static $_table_name = 'legacy_soft_children';
	protected static $_properties = array('id' => array('data_type' => 'int'), 'parent_id', 'name', 'deleted_at');
	protected static $_belongs_to = array('parent' => array(
		'model_to' => LegacySoftParent::class, 'key_from' => 'parent_id', 'key_to' => 'id',
	));
}

class LegacyTreeNode extends Orm\Model_Nestedset
{
	protected static $_table_name = 'legacy_tree_nodes';
	protected static $_properties = array('id' => array('data_type' => 'int'), 'left_id', 'right_id', 'title');
	protected static $_tree = array('title_field' => 'title');
	protected static $_has_many = array('attributes' => array(
		'model_to' => LegacyTreeAttribute::class, 'key_from' => 'id', 'key_to' => 'node_id',
	));
	protected static $_eav = array('attributes');
}

class LegacyTreeAttribute extends Orm\Model
{
	protected static $_table_name = 'legacy_tree_attributes';
	protected static $_properties = array('id' => array('data_type' => 'int'), 'node_id', 'attribute', 'value');
}
