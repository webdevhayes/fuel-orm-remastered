<?php

use PHPUnit\Framework\TestCase;

final class HydrationRegressionTest extends TestCase
{
	private Database_Hydration_Connection $db;
	private string $connection;

	protected function setUp(): void
	{
		Orm\Model::flush_cache(null);
		$this->connection = 'orm-hydration-'.bin2hex(random_bytes(6));
		$this->db = Database_Connection::instance($this->connection, array(
			'type' => 'hydration',
			'connection' => array('dsn' => 'sqlite::memory:', 'username' => null, 'password' => null),
			'identifier' => '"',
			'charset' => null,
			'profiling' => false,
		));
		HydrationModel::set_connection($this->connection);
		foreach (array(
			'CREATE TABLE hydration_parents (id INTEGER PRIMARY KEY, group_id INTEGER, title TEXT)',
			'CREATE TABLE hydration_groups (id INTEGER PRIMARY KEY, title TEXT)',
			'CREATE TABLE hydration_children (id INTEGER PRIMARY KEY, parent_id INTEGER, title TEXT)',
			'CREATE TABLE hydration_leaves (id INTEGER PRIMARY KEY, child_id INTEGER, title TEXT)',
			'CREATE TABLE hydration_profiles (id INTEGER PRIMARY KEY, parent_id INTEGER, title TEXT)',
			'CREATE TABLE hydration_tags (id INTEGER PRIMARY KEY, title TEXT)',
			'CREATE TABLE hydration_parents_tags (parent_id INTEGER, tag_id INTEGER, PRIMARY KEY(parent_id, tag_id))',
			"INSERT INTO hydration_parents VALUES (1, NULL, 'parent')",
			"INSERT INTO hydration_groups VALUES (1, 'old'), (2, 'new')",
			"INSERT INTO hydration_tags VALUES (1, 'one'), (2, 'two'), (3, 'three')",
		) as $sql)
		{
			$this->db->query(DB::UPDATE, $sql, false);
		}
		$this->db->queryCount = 0;
	}

	protected function tearDown(): void
	{
		Orm\Model::flush_cache(null);
		$this->db->disconnect();
	}

	public function testEmptyEagerRelationsAreFetchedWithoutAdditionalQueries(): void
	{
		$parent = HydrationParent::query()->related('children')->related('tags')
			->related('profile')->related('group')->get_one();
		self::assertSame(1, $this->db->queryCount);
		foreach (array('children', 'tags', 'profile', 'group') as $relation)
		{
			self::assertTrue($parent->is_fetched($relation), $relation.' was not marked fetched');
		}
		self::assertSame(array(), $parent->children);
		self::assertSame(array(), $parent->tags);
		self::assertNull($parent->profile);
		self::assertNull($parent->group);
		self::assertSame(1, $this->db->queryCount);
		self::assertFalse($parent->is_changed());
	}

	public function testCachedObjectsRememberEmptyRelationsFromSubsequentEagerQuery(): void
	{
		$parent = HydrationParent::find(1);
		self::assertSame($parent, HydrationParent::query()->related('children')->related('profile')->get_one());
		$count = $this->db->queryCount;
		self::assertTrue($parent->is_fetched('children'));
		self::assertTrue($parent->is_fetched('profile'));
		self::assertSame(array(), $parent->children);
		self::assertNull($parent->profile);
		self::assertSame($count, $this->db->queryCount);
	}

	public function testNestedOuterJoinsRetainPopulatedSiblingsAndEmptyChildren(): void
	{
		$this->seedChildren();
		$this->db->query(DB::INSERT, 'INSERT INTO hydration_parents_tags VALUES (1, 1), (1, 2)', false);
		$parent = HydrationParent::query()->related('children')->related('children.leaves')->related('tags')->related('profile')->get_one();
		$count = $this->db->queryCount;
		self::assertCount(2, $parent->children);
		self::assertCount(2, $parent->tags);
		self::assertCount(1, $parent->children[10]->leaves);
		self::assertSame('leaf', $parent->children[10]->leaves[100]->title);
		self::assertSame(array(), $parent->children[11]->leaves);
		self::assertNull($parent->profile);
		self::assertSame($count, $this->db->queryCount);
	}

	public function testMissingNestedParentsDoNotCreatePhantomModels(): void
	{
		$parent = HydrationParent::query()->related('children')->related('children.leaves')->get_one();
		self::assertTrue($parent->is_fetched('children'));
		self::assertSame(array(), $parent->children);
		self::assertSame(1, $this->db->queryCount);
	}

	public function testRepeatedEagerFindPreservesPendingRelationAdditionsAndRemovals(): void
	{
		$this->db->query(DB::INSERT, 'INSERT INTO hydration_parents_tags VALUES (1, 1), (1, 2)', false);
		$parent = HydrationParent::query()->related('tags')->get_one();
		unset($parent->tags[1]);
		$parent->tags[3] = HydrationTag::find(3);
		$diff = $parent->get_diff();
		self::assertTrue($parent->is_changed('tags'));
		self::assertSame($parent, HydrationParent::query()->related('tags')->get_one());
		self::assertSame(array(2, 3), array_keys($parent->tags));
		self::assertSame($diff, $parent->get_diff());
		self::assertTrue($parent->save(false));
		self::assertSame(array(2, 3), array_column($this->db->query(DB::SELECT,
			'SELECT tag_id FROM hydration_parents_tags ORDER BY tag_id', false)->as_array(), 'tag_id'));
	}

	public function testLoadingAnotherRelationDoesNotErasePendingBelongsToChange(): void
	{
		$this->db->query(DB::UPDATE, 'UPDATE hydration_parents SET group_id = 1', false);
		$this->seedChildren();
		$parent = HydrationParent::query()->related('group')->get_one();
		$newGroup = HydrationGroup::find(2);
		$parent->group = $newGroup;
		$diff = $parent->get_diff();
		self::assertSame($parent, HydrationParent::query()->related('children')->get_one());
		self::assertSame($newGroup, $parent->group);
		self::assertSame($diff, $parent->get_diff());
		self::assertTrue($parent->save(false));
		self::assertSame(2, $this->db->query(DB::SELECT, 'SELECT group_id FROM hydration_parents WHERE id = 1', false)->get('group_id'));
	}

	public function testDeletingRelatedChildDoesNotErasePendingBelongsToChange(): void
	{
		$this->db->query(DB::UPDATE, 'UPDATE hydration_parents SET group_id = 1', false);
		$this->seedChildren();
		$parent = HydrationParent::query()->related('group')->related('children')->get_one();
		$parent->group = HydrationGroup::find(2);
		foreach ($parent->children as $key => $child)
		{
			unset($parent->children[$key]);
			$child->delete(false);
		}
		self::assertTrue($parent->is_changed('group'));
		self::assertTrue($parent->save(false));
		self::assertSame(2, $this->db->query(DB::SELECT, 'SELECT group_id FROM hydration_parents WHERE id = 1', false)->get('group_id'));
	}

	public function testNewNestedEagerPathsPopulateAlreadyCachedChildren(): void
	{
		$this->seedChildren();
		$parent = HydrationParent::query()->related('children')->get_one();
		$child = $parent->children[10];
		$child->title = 'unsaved';
		self::assertFalse($child->is_fetched('leaves'));
		self::assertSame($parent, HydrationParent::query()->related('children')->related('children.leaves')->get_one());
		$count = $this->db->queryCount;
		self::assertTrue($child->is_fetched('leaves'));
		self::assertTrue($parent->children[11]->is_fetched('leaves'));
		self::assertCount(1, $child->leaves);
		self::assertSame(array(), $parent->children[11]->leaves);
		self::assertSame('unsaved', $child->title);
		self::assertTrue($child->is_changed('title'));
		self::assertSame($count, $this->db->queryCount);
	}

	public function testNestedEagerLoadPreservesRemovedChildrenAndNewChildAssignments(): void
	{
		$this->seedChildren();
		$parent = HydrationParent::query()->related('children')->get_one();
		unset($parent->children[10]);
		$added = HydrationChild::forge(array('title' => 'unsaved'));
		$parent->children[] = $added;
		$diff = $parent->get_diff();
		HydrationParent::query()->related('children')->related('children.leaves')->get_one();
		self::assertCount(2, $parent->children);
		self::assertArrayNotHasKey(10, $parent->children);
		self::assertSame($added, end($parent->children));
		self::assertSame($diff, $parent->get_diff());
		self::assertTrue($parent->children[11]->is_fetched('leaves'));
	}

	public function testCacheBypassReturnsFreshSnapshotWithoutChangingCachedRelations(): void
	{
		$this->seedChildren();
		$parent = HydrationParent::query()->related('children')->get_one();
		unset($parent->children[10]);
		$originalDiff = $parent->get_diff();
		$fresh = HydrationParent::query()->from_cache(false)->related('children')->get_one();
		self::assertNotSame($parent, $fresh);
		self::assertCount(2, $fresh->children);
		self::assertCount(1, $parent->children);
		self::assertSame($originalDiff, $parent->get_diff());
	}

	public function testRepeatedEagerQueryDoesNotReplacePendingSingularAssignmentOrNull(): void
	{
		$this->db->query(DB::UPDATE, 'UPDATE hydration_parents SET group_id = 1', false);
		$parent = HydrationParent::query()->related('group')->get_one();
		$newGroup = HydrationGroup::find(2);
		$parent->group = $newGroup;
		$diff = $parent->get_diff();
		HydrationParent::query()->related('group')->get_one();
		self::assertSame($newGroup, $parent->group);
		self::assertSame('new', $newGroup->title);
		self::assertSame($diff, $parent->get_diff());
		$parent->group = null;
		$diff = $parent->get_diff();
		HydrationParent::query()->related('group')->get_one();
		self::assertNull($parent->group);
		self::assertSame($diff, $parent->get_diff());
	}

	public function testEmptyHydrationRowCanBeFollowedByPopulatedSingularRelation(): void
	{
		$this->assertMixedSingularHydrationRows(array(null, 1));
	}

	public function testEmptyHydrationRowDoesNotOverwritePopulatedSingularRelation(): void
	{
		$this->assertMixedSingularHydrationRows(array(1, null));
	}

	private function assertMixedSingularHydrationRows(array $ids): void
	{
		$query = HydrationParent::query();
		$models = array(
			't0' => array('model' => HydrationParent::class, 'pk' => array('id'),
				'columns' => array('t0_id' => 'id'), 'relation' => null, 'singular' => true),
			't1' => array('model' => HydrationGroup::class, 'pk' => array('id'),
				'columns' => array('t1_id' => 'id', 't1_title' => 'title'), 'relation' => 'group', 'singular' => true),
		);
		$result = array();
		foreach ($ids as $id)
		{
			$query->process_row(array('t0_id' => 1, 't1_id' => $id, 't1_title' => $id ? 'loaded' : null), $models, $result);
		}
		$parent = HydrationParent::forge($result[1], false);
		self::assertTrue($parent->is_fetched('group'));
		self::assertInstanceOf(HydrationGroup::class, $parent->group);
		self::assertSame(1, $parent->group->id);
		self::assertSame('loaded', $parent->group->title);
		self::assertSame(0, $this->db->queryCount);
	}

	private function seedChildren(): void
	{
		$this->db->query(DB::INSERT, "INSERT INTO hydration_children VALUES (10, 1, 'first'), (11, 1, 'second')", false);
		$this->db->query(DB::INSERT, "INSERT INTO hydration_leaves VALUES (100, 10, 'leaf')", false);
	}
}

class Database_Hydration_Connection extends Database_PDO_Connection
{
	public int $queryCount = 0;

	public function query($type, $sql, $as_object, $caching = null)
	{
		++$this->queryCount;
		return parent::query($type, $sql, $as_object, $caching);
	}
}

abstract class HydrationModel extends Orm\Model
{
	protected static $_connection;
}

class HydrationParent extends HydrationModel
{
	protected static $_table_name = 'hydration_parents';
	protected static $_properties = array('id' => array('data_type' => 'int'), 'group_id', 'title');
	protected static $_belongs_to = array('group' => array('model_to' => 'HydrationGroup', 'key_from' => 'group_id', 'key_to' => 'id'));
	protected static $_has_one = array('profile' => array('model_to' => 'HydrationProfile', 'key_from' => 'id', 'key_to' => 'parent_id'));
	protected static $_has_many = array('children' => array('model_to' => 'HydrationChild', 'key_from' => 'id', 'key_to' => 'parent_id'));
	protected static $_many_many = array('tags' => array(
		'model_to' => 'HydrationTag', 'key_from' => 'id', 'key_to' => 'id',
		'table_through' => 'hydration_parents_tags', 'key_through_from' => 'parent_id', 'key_through_to' => 'tag_id',
	));
}

class HydrationChild extends HydrationModel
{
	protected static $_table_name = 'hydration_children';
	protected static $_properties = array('id' => array('data_type' => 'int'), 'parent_id', 'title');
	protected static $_belongs_to = array('parent' => array('model_to' => 'HydrationParent', 'key_from' => 'parent_id', 'key_to' => 'id'));
	protected static $_has_many = array('leaves' => array('model_to' => 'HydrationLeaf', 'key_from' => 'id', 'key_to' => 'child_id'));
}

class HydrationLeaf extends HydrationModel
{
	protected static $_table_name = 'hydration_leaves';
	protected static $_properties = array('id' => array('data_type' => 'int'), 'child_id', 'title');
}

class HydrationProfile extends HydrationModel
{
	protected static $_table_name = 'hydration_profiles';
	protected static $_properties = array('id' => array('data_type' => 'int'), 'parent_id', 'title');
}

class HydrationGroup extends HydrationModel
{
	protected static $_table_name = 'hydration_groups';
	protected static $_properties = array('id' => array('data_type' => 'int'), 'title');
}

class HydrationTag extends HydrationModel
{
	protected static $_table_name = 'hydration_tags';
	protected static $_properties = array('id' => array('data_type' => 'int'), 'title');
}
