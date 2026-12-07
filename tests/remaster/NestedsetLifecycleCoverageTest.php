<?php
use PHPUnit\Framework\TestCase;

class CoverageNestedNode extends Orm\Model_Nestedset
{
    public static string $testTable = 'coverage_nested_nodes';
    public static function table() { return static::$testTable; }
    protected static $_table_name = 'coverage_nested_nodes';
    protected static $_properties = ['id' => ['data_type' => 'int'], 'left_id', 'right_id', 'title', 'slug'];
    protected static $_tree = ['title_field' => 'title'];
    protected static $_has_many = ['notes' => ['model_to' => CoverageNestedNote::class, 'key_from' => 'id', 'key_to' => 'node_id']];
}
class CoverageNestedForest extends Orm\Model_Nestedset
{
    public static string $testTable = 'coverage_nested_forest';
    public static function table() { return static::$testTable; }
    protected static $_table_name = 'coverage_nested_forest';
    protected static $_properties = ['id' => ['data_type' => 'int'], 'left_id', 'right_id', 'title', 'tree_id'];
    protected static $_tree = ['title_field' => 'title', 'tree_field' => 'tree_id'];
}
class CoverageNestedDefaults extends Orm\Model_Nestedset
{
    public static string $testTable = 'coverage_nested_nodes';
    public static function table() { return static::$testTable; }
    protected static $_table_name = 'coverage_nested_nodes';
    protected static $_properties = ['id', 'left_id', 'right_id', 'title', 'slug'];
}
class CoverageNestedCompound extends CoverageNestedNode
{
    protected static $_primary_key = ['id', 'title'];
}
// An application-defined write-only operation can use the protected operation
// protocol while leaving inherited query operations to reject it explicitly.
class CoverageNestedRenameOperation extends CoverageNestedNode
{
    public function rename_branch(string $title)
    {
        $this->title=$title;
        $this->_node_operation=['action'=>'rename_branch','related'=>[],'single'=>true,'to'=>null];
        return $this;
    }
    public function save($cascade=null,$use_transaction=false)
    {
        if(($this->_node_operation['action']??null)==='rename_branch')$this->_node_operation=[];
        return parent::save($cascade,$use_transaction);
    }
}
class CoverageNestedNote extends Orm\Model
{
    public static string $testTable = 'coverage_nested_notes';
    public static function table() { return static::$testTable; }
    protected static $_table_name = 'coverage_nested_notes';
    protected static $_properties = ['id' => ['data_type' => 'int'], 'node_id', 'body'];
}

final class NestedsetLifecycleCoverageTest extends TestCase
{
    public function testWriteOnlyExtensionOperationRejectsQueriesAndCanStillPersistItsRename(): void
    {
        $node=CoverageNestedRenameOperation::find(2);
        foreach(['get','get_one'] as $method){
            $node->rename_branch('Renamed branch');
            try{$node->$method();self::fail('Write-only application operations cannot be interpreted as inherited queries');}
            catch(OutOfBoundsException $error){self::assertStringContainsString('rename_branch() operation',$error->getMessage());}
        }
        self::assertTrue($node->save());
        Orm\Model::flush_cache(CoverageNestedRenameOperation::class);
        self::assertSame('Renamed branch',CoverageNestedRenameOperation::find(2)->title);
    }
    private Database_Connection $db;
    private mixed $active;
    private bool $mysql;
    private array $tables;
    protected function setUp(): void
    {
        Orm\Model::flush_cache(null);
        $name = 'nestedset-coverage-'.bin2hex(random_bytes(5));
        $this->active = Config::get('db.active');
        $this->mysql = in_array($this->name(), ['testInsertionsMakeRoomAndKeepCachedNodesInSync','testMovesReindexEntireSubtreesInBothDirections','testDeletingABranchPromotesItsChildrenAndClosesTheGap','testDeleteTreeRemovesDescendantsAndReindexesSurvivors','testNewRootsAndForestInsertionsChooseOrInheritTreeIds'], true);
        $config = ['type'=>'pdo','connection'=>['dsn'=>'sqlite::memory:'],'identifier'=>'"','charset'=>null,'profiling'=>false];
        if ($this->mysql) {
            self::assertNotFalse(getenv('FUEL_TEST_MYSQL_DSN'), 'Set FUEL_TEST_MYSQL_DSN for nested set mutation tests.');
            $config['connection'] = ['dsn'=>getenv('FUEL_TEST_MYSQL_DSN'),'username'=>getenv('FUEL_TEST_MYSQL_USER') ?: 'root','password'=>getenv('FUEL_TEST_MYSQL_PASSWORD') ?: ''];
            $config['identifier'] = '`';
        }
        $this->db = Database_Connection::instance($name, $config);
        $suffix = bin2hex(random_bytes(5));
        $this->tables = ['coverage_nested_nodes'=>'coverage_ns_nodes_'.$suffix,'coverage_nested_forest'=>'coverage_ns_forest_'.$suffix,'coverage_nested_notes'=>'coverage_ns_notes_'.$suffix];
        CoverageNestedNode::$testTable = $this->tables['coverage_nested_nodes'];
        CoverageNestedDefaults::$testTable = $this->tables['coverage_nested_nodes'];
        CoverageNestedForest::$testTable = $this->tables['coverage_nested_forest'];
        CoverageNestedNote::$testTable = $this->tables['coverage_nested_notes'];
        Config::set('db.active', $name);
        foreach ([CoverageNestedNode::class, CoverageNestedForest::class, CoverageNestedDefaults::class, CoverageNestedNote::class] as $model) $model::set_connection($name);
        foreach ([
            'CREATE TABLE coverage_nested_nodes (id INTEGER PRIMARY KEY, left_id INTEGER, right_id INTEGER, title TEXT, slug TEXT)',
            'CREATE TABLE coverage_nested_forest (id INTEGER PRIMARY KEY, left_id INTEGER, right_id INTEGER, title TEXT, tree_id INTEGER)',
            'CREATE TABLE coverage_nested_notes (id INTEGER PRIMARY KEY, node_id INTEGER, body TEXT)',
            "INSERT INTO coverage_nested_nodes VALUES (1,1,12,'root','root'), (2,2,7,'branch','branch'), (3,3,4,'first leaf','first'), (4,5,6,'second leaf','second'), (5,8,9,'middle','middle'), (6,10,11,'last','last')",
            "INSERT INTO coverage_nested_notes VALUES (1,2,'branch note')",
            "INSERT INTO coverage_nested_forest VALUES (1,1,6,'one',1), (2,2,3,'child one',1), (3,4,5,'child two',1), (4,1,4,'two',2), (5,2,3,'other child',2)",
        ] as $sql) {
            if ($this->mysql) $sql = str_replace('INTEGER PRIMARY KEY', 'INTEGER PRIMARY KEY AUTO_INCREMENT', $sql);
            $this->db->query(DB::UPDATE, strtr($sql, $this->tables), false);
        }
    }
    protected function tearDown(): void
    {
        if (isset($this->db) && $this->mysql) foreach ($this->tables as $table) $this->db->query(DB::UPDATE, 'DROP TABLE IF EXISTS '.$table, false);
        if (isset($this->db)) $this->db->disconnect();
        Config::set('db.active', $this->active);
        Orm\Model::flush_cache(null);
    }
    private function titles(?array $nodes): array { return array_map(static fn ($node) => $node->title, array_values($nodes ?? [])); }
    private function bounds(string $table = 'coverage_nested_nodes'): array
    {
        return $this->db->query(DB::SELECT, 'SELECT id,left_id,right_id FROM '.($this->tables[$table] ?? $table).' ORDER BY left_id', false)->as_array();
    }
    public function testTreeConfigurationProtectsItsStructuralColumns(): void
    {
        self::assertSame(['left_id','right_id'], CoverageNestedDefaults::tree_config('read-only'));
        self::assertSame(['left_id','right_id','tree_id'], CoverageNestedForest::tree_config('read-only'));
        self::assertSame('left_id', CoverageNestedNode::tree_config()['left_field']);
        self::assertNull(CoverageNestedNode::tree_config('unknown'));
        $node = CoverageNestedNode::find(2);
        $node->set('left_id', 2);
        $node->title = 'renamed';
        self::assertTrue($node->save());
        self::assertSame('renamed', $node->get('title'));
        $this->expectException(InvalidArgumentException::class);
        $node->left_id = 999;
    }
    public function testReadOnlyColumnsCannotBeUnset(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $node = CoverageNestedNode::find(2);
        unset($node->right_id);
    }
    public function testOrdinaryCustomDataCanBeUnset(): void
    {
        $node = CoverageNestedNode::find(2);
        $node->custom = 'temporary';
        unset($node->custom);
        self::assertFalse(isset($node->custom));
    }
    public function testFrozenNodesRejectEdits(): void
    {
        $node = CoverageNestedNode::find(2);
        $node->freeze();
        try { $this->expectException(Orm\FrozenObject::class); $node->set('title','changed'); }
        finally { $node->unfreeze(); }
    }
    public function testCompoundKeysAreRejected(): void
    {
        $this->expectException(OutOfBoundsException::class);
        new CoverageNestedCompound();
    }
    public function testAllStructuralQueriesReturnTheExpectedNodes(): void
    {
        $root = CoverageNestedNode::find(1);
        $branch = CoverageNestedNode::find(2);
        $leaf = CoverageNestedNode::find(3);
        self::assertSame($root, $leaf->root()->get_one());
        self::assertSame(['root'], $this->titles($leaf->roots()->get()));
        self::assertSame($branch, $leaf->parent()->get_one());
        self::assertSame(['branch','middle','last'], $this->titles($root->children()->get()));
        self::assertSame(['root','branch'], $this->titles($leaf->ancestors()->get()));
        self::assertSame(['branch','first leaf','second leaf','middle','last'], $this->titles($root->descendants()->get()));
        self::assertSame(['first leaf','second leaf','middle','last'], $this->titles($root->leaf_descendants()->get()));
        self::assertSame(['branch','middle','last'], $this->titles($branch->siblings()->get()));
        self::assertNull($root->siblings()->get());
        self::assertSame($branch, $root->first_child()->get_one());
        self::assertSame('last', $root->last_child()->get_one()->title);
        self::assertSame('middle', $branch->next_sibling()->get_one()->title);
        self::assertSame($branch, CoverageNestedNode::find(5)->previous_sibling()->get_one());
        self::assertSame('root/branch/first leaf', $leaf->path()->get());
        self::assertSame('branch/first leaf', $leaf->path(false)->get());
        self::assertSame([], CoverageNestedNode::forge()->ancestors()->get());
    }
    public function testPredicatesDepthAndCountsDistinguishRootsBranchesAndLeaves(): void
    {
        $root=CoverageNestedNode::find(1); $branch=CoverageNestedNode::find(2); $leaf=CoverageNestedNode::find(3);
        self::assertTrue($root->is_root()); self::assertFalse($leaf->is_root());
        self::assertTrue($leaf->is_leaf()); self::assertFalse($branch->is_leaf());
        self::assertTrue($leaf->is_child()); self::assertFalse($root->is_child());
        self::assertTrue($leaf->is_child_of($branch)); self::assertFalse($leaf->is_child_of($root));
        self::assertTrue($leaf->is_descendant_of($root)); self::assertFalse($root->is_descendant_of($leaf));
        self::assertTrue($branch->is_parent_of($leaf)); self::assertTrue($root->is_ancestor_of($leaf));
        self::assertFalse($leaf->is_ancestor_of($root));
        self::assertTrue($leaf->has_parent()); self::assertFalse($root->has_parent());
        self::assertTrue($branch->has_children()); self::assertFalse($leaf->has_children());
        self::assertFalse($branch->has_previous_sibling()); self::assertTrue($branch->has_next_sibling());
        self::assertTrue(CoverageNestedNode::find(6)->has_previous_sibling()); self::assertFalse(CoverageNestedNode::find(6)->has_next_sibling());
        self::assertTrue($branch->has_siblings()); self::assertFalse($root->has_siblings());
        self::assertSame(3,$root->count_children()); self::assertSame(0,$leaf->count_children());
        self::assertEquals(5,$root->count_descendants()); self::assertEquals(2,$leaf->depth());
        self::assertEquals(0,$root->depth()); self::assertFalse(CoverageNestedNode::forge()->depth());
        self::assertTrue($root->is_same_tree_as($leaf)); self::assertFalse($root->is_same_tree_as(CoverageNestedForest::find(1)));
    }
    public function testDumpTreeSupportsArrayAndObjectChildrenAndUriPaths(): void
    {
        $root=CoverageNestedNode::find(1);
        $tree=$root->dump_tree(false,'nodes','display','slug');
        self::assertSame([2,5,6],array_keys($tree[1]['nodes']));
        self::assertSame('/branch/first leaf',$tree[1]['nodes'][2]['nodes'][3]['display']);
        self::assertSame('/branch/first',$tree[1]['nodes'][2]['nodes'][3]['path_slug']);
        self::assertSame([],$tree[1]['nodes'][5]['nodes']);
        $tree=$root->dump_tree(true,'nodes','display','slug');
        self::assertSame($root,$tree);
        self::assertSame('/branch/first',$tree->nodes[2]->nodes[3]->path_slug);
        self::assertSame('/',$tree->display);
    }
    public function testQueryObjectsAndRelatedNodesCanBeChained(): void
    {
        $root=CoverageNestedNode::find(1);
        self::assertCount(6,$root->get());
        self::assertSame(1,$root->get_one()->id);
        self::assertSame('branch',$root->get_one(CoverageNestedNode::query()->where('id',2))->title);
        self::assertSame('branch note',$root->related('notes')->get_query()->where('id',2)->get_one()->notes[1]->body);
        self::assertCount(6,$root->related(['notes'])->get());
        self::assertCount(6,$root->related(['notes'=>[]])->get());
        self::assertCount(3,$root->children()->get_query()->get());
    }
    public function testGetOneRejectsAnUnrelatedArgument(): void
    {
        $this->expectException(OutOfBoundsException::class);
        CoverageNestedNode::find(1)->get_one('invalid');
    }
    public function testQueryGetterReturnsNodesWithoutAReferenceNotice(): void
    {
        $root = CoverageNestedNode::find(1);
        set_error_handler(static function ($severity, $message, $file, $line) {
            throw new ErrorException($message, 0, $severity, $file, $line);
        });
        try {
            self::assertCount(6, $root->get($root->get_query()));
        } finally {
            restore_error_handler();
        }
    }
    public function testDefaultTreeWithoutTitleRejectsPaths(): void
    {
        $this->expectException(OutOfBoundsException::class);
        CoverageNestedDefaults::find(1)->path()->get();
    }
    public function testSingleTreeRejectsMultiTreeSelection(): void
    {
        $this->expectException(BadMethodCallException::class);
        CoverageNestedNode::forge()->set_tree_id(1);
    }
    public function testForestQueriesAreScopedToTheSelectedTree(): void
    {
        $selector=CoverageNestedForest::forge()->set_tree_id(2);
        self::assertSame(2,$selector->get_tree_id());
        self::assertSame('two',$selector->root()->get_one()->title);
        self::assertSame(['one','two'],$this->titles($selector->roots()->get()));
        self::assertSame(['child one','child two'],$this->titles(CoverageNestedForest::find(1)->children()->get()));
        self::assertSame(1,CoverageNestedForest::find(2)->get_tree_id());
        self::assertTrue(CoverageNestedForest::find(1)->is_same_tree_as(CoverageNestedForest::find(2)));
        self::assertFalse(CoverageNestedForest::find(1)->is_same_tree_as(CoverageNestedForest::find(4)));
        self::assertCount(2,$selector->build_query(false)->get());
        $this->expectException(OutOfRangeException::class);
        CoverageNestedForest::forge()->get_tree_id();
    }
    public function testInsertionsMakeRoomAndKeepCachedNodesInSync(): void
    {
        $root=CoverageNestedNode::find(1); $branch=CoverageNestedNode::find(2); $last=CoverageNestedNode::find(6);
        $first=CoverageNestedNode::forge(['title'=>'new first','slug'=>'new-first']);
        self::assertTrue($first->first_child($root)->save(null,true));
        self::assertSame(2,$first->left_id); self::assertSame(4,$branch->left_id);
        $next=CoverageNestedNode::forge(['title'=>'new next']);
        self::assertTrue($next->sibling($first->id)->save());
        $before=CoverageNestedNode::forge(['title'=>'new before']);
        self::assertTrue($before->previous_sibling($last)->save());
        $end=CoverageNestedNode::forge(['title'=>'new last']);
        self::assertTrue($end->child($root)->save());
        self::assertSame(['new first','new next','branch','middle','new before','last','new last'],$this->titles($root->children()->get()));
        self::assertSame(20,$root->right_id);
        self::assertCount(10,$this->bounds());
    }
    public function testMovesReindexEntireSubtreesInBothDirections(): void
    {
        $root=CoverageNestedNode::find(1); $branch=CoverageNestedNode::find(2); $middle=CoverageNestedNode::find(5); $last=CoverageNestedNode::find(6);
        self::assertTrue($branch->next_sibling($last->id)->save(null,true));
        self::assertSame(['middle','last','branch'],$this->titles($root->children()->get()));
        self::assertSame(7,CoverageNestedNode::find(3)->left_id);
        self::assertTrue($branch->previous_sibling($middle)->save());
        self::assertSame(2,$branch->left_id);
        self::assertTrue($last->first_child($branch)->save());
        self::assertSame(['last','first leaf','second leaf'],$this->titles($branch->children()->get()));
        self::assertTrue($last->last_child($root)->save());
        self::assertSame(['branch','middle','last'],$this->titles($root->children()->get()));
        self::assertTrue($branch->first_child($branch)->save());
        self::assertSame(2,$branch->left_id);
    }
    public function testDeletingABranchPromotesItsChildrenAndClosesTheGap(): void
    {
        $root=CoverageNestedNode::find(1); $leaf=CoverageNestedNode::find(3);
        self::assertNotFalse(CoverageNestedNode::find(2)->delete(null,true));
        self::assertSame(['first leaf','second leaf','middle','last'],$this->titles($root->children()->get()));
        self::assertSame(2,$leaf->left_id);
        self::assertSame(10,$root->right_id);
        self::assertNotFalse($leaf->delete());
        self::assertSame(['second leaf','middle','last'],$this->titles($root->children()->get()));
    }
    public function testDeleteTreeRemovesDescendantsAndReindexesSurvivors(): void
    {
        $root=CoverageNestedNode::find(1); $last=CoverageNestedNode::find(6);
        self::assertNotFalse(CoverageNestedNode::find(2)->delete_tree(null,true));
        self::assertSame(['middle','last'],$this->titles($root->children()->get()));
        self::assertSame(4,$last->left_id);
        self::assertSame(6,$root->right_id);
        self::assertNotFalse($root->delete_tree());
        self::assertSame([],$this->bounds());
    }
    public function testRootWithMultipleChildrenCannotBeDeleted(): void
    {
        $this->expectException(DomainException::class);
        CoverageNestedNode::find(1)->delete();
    }
    public function testAdditionalSingleTreeRootIsRejected(): void
    {
        $this->expectException(OutOfBoundsException::class);
        CoverageNestedNode::forge(['title'=>'duplicate'])->save();
    }
    public function testNewRootsAndForestInsertionsChooseOrInheritTreeIds(): void
    {
        $this->db->query(DB::DELETE,'DELETE FROM '.CoverageNestedNode::table(),false);
        $root=CoverageNestedNode::forge(['title'=>'new root']);
        self::assertTrue($root->save());
        self::assertSame([1,2],[$root->left_id,$root->right_id]);
        $forest=CoverageNestedForest::forge(['title'=>'three']);
        self::assertTrue($forest->save()); self::assertEquals(3,$forest->tree_id);
        $forest4=CoverageNestedForest::forge(['title'=>'four'])->set_tree_id(4);
        self::assertTrue($forest4->save()); self::assertEquals(4,$forest4->tree_id);
        $child=CoverageNestedForest::forge(['title'=>'new child']);
        self::assertTrue($child->child($forest)->save()); self::assertEquals(3,$child->tree_id);
        self::assertNotFalse($child->delete());
        self::assertSame(2,$forest->right_id);
    }
    public function testForestMovesCannotCrossTreeBoundaries(): void
    {
        $this->expectException(OutOfBoundsException::class);
        CoverageNestedForest::find(2)->child(CoverageNestedForest::find(4))->save();
    }
    public function testInsertionTargetsMustUseTheSameModel(): void
    {
        $this->expectException(OutOfBoundsException::class);
        CoverageNestedNode::forge(['title'=>'new'])->child(CoverageNestedForest::find(1))->save();
    }
    public function testUnsupportedNewNodeSaveOperationRollsBack(): void
    {
        $this->expectException(OutOfBoundsException::class);
        CoverageNestedNode::forge(['title'=>'new'])->root()->save(null,true);
    }
    public function testUnsupportedExistingNodeSaveOperationRollsBack(): void
    {
        $this->expectException(OutOfBoundsException::class);
        CoverageNestedNode::find(1)->root()->save(null,true);
    }
    public function testDeleteDatabaseFailureRollsBackAndPreservesTheNode(): void
    {
        $this->db->query(DB::UPDATE, 'CREATE TRIGGER coverage_fail_delete BEFORE DELETE ON '.CoverageNestedNode::table()." WHEN OLD.id = 3 BEGIN SELECT RAISE(ABORT, 'blocked leaf deletion'); END", false);
        try {
            CoverageNestedNode::find(3)->delete(null, true);
            self::fail('The database failure must propagate.');
        } catch (Database_Exception $error) {
            self::assertStringContainsString('blocked leaf deletion', $error->getMessage());
        }
        self::assertSame(6, (int) $this->db->query(DB::SELECT, 'SELECT COUNT(*) AS total FROM '.CoverageNestedNode::table(), false)->get('total'));
    }
    public function testDeleteTreeDatabaseFailureRollsBackAndPreservesDescendants(): void
    {
        $this->db->query(DB::UPDATE, 'CREATE TRIGGER coverage_fail_subtree BEFORE DELETE ON '.CoverageNestedNode::table()." WHEN OLD.id = 3 BEGIN SELECT RAISE(ABORT, 'blocked subtree deletion'); END", false);
        try {
            CoverageNestedNode::find(2)->delete_tree(null, true);
            self::fail('The database failure must propagate.');
        } catch (Database_Exception $error) {
            self::assertStringContainsString('blocked subtree deletion', $error->getMessage());
        }
        self::assertSame(6, (int) $this->db->query(DB::SELECT, 'SELECT COUNT(*) AS total FROM '.CoverageNestedNode::table(), false)->get('total'));
    }
    public function testDeleteTreeRefusesToContinueWhenAFrozenChildCannotBeDeleted(): void
    {
        $leaf = CoverageNestedNode::find(3);
        $leaf->freeze();
        try {
            $this->expectException(UnexpectedValueException::class);
            $this->expectExceptionMessage('delete of child node with PK "3" failed.');
            CoverageNestedNode::find(2)->delete_tree(null, true);
        } finally {
            $leaf->unfreeze();
        }
    }
}
