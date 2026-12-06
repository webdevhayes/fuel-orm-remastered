<?php
require_once __DIR__.'/ModelQueryLifecycleCoverageTest.php';

class CoverageSoftLifecycle extends Orm\Model_Soft
{
    protected static $_table_name='coverage_soft_lifecycle';
    protected static $_properties=['id','title','parent_id','deleted_at'];
}
class CoverageSoftMysqlLifecycle extends CoverageSoftLifecycle
{
    protected static $_soft_delete=['mysql_timestamp'=>true];
}
class CoverageSoftGraph extends CoverageSoftLifecycle
{
    protected static $_has_many=['children'=>['model_to'=>CoverageSoftLifecycle::class,'key_from'=>'id','key_to'=>'parent_id','cascade_delete'=>true]];
    protected static $_has_one=['child'=>['model_to'=>CoverageSoftLifecycle::class,'key_from'=>'id','key_to'=>'parent_id','cascade_delete'=>true]];
}
class CoverageSoftPlainGraph extends CoverageSoftLifecycle
{
    protected static $_has_many=['children'=>['model_to'=>CoverageLifecycleComment::class,'key_from'=>'id','key_to'=>'article_id','cascade_delete'=>true]];
}
class CoverageSoftVeto extends CoverageSoftLifecycle
{
    public function save($cascade=null,$use_transaction=false){return $this->title==='veto' ? false : parent::save($cascade,$use_transaction);}
}
class CoverageSoftThrowing extends CoverageSoftLifecycle
{
    public function save($cascade=null,$use_transaction=false){if($this->title==='blocked')throw new DomainException('Restoration blocked by model policy');return parent::save($cascade,$use_transaction);}
}
class CoverageSoftVetoGraph extends CoverageSoftLifecycle
{
    protected static $_has_many=['children'=>['model_to'=>CoverageSoftVeto::class,'key_from'=>'id','key_to'=>'parent_id','cascade_delete'=>true]];
}
class CoverageTemporalLifecycle extends Orm\Model_Temporal
{
    protected static $_table_name='coverage_temporal_lifecycle';
    protected static $_properties=['id','title','parent_id','temporal_start','temporal_end'];
    protected static $_temporal=[];
}
class CoverageTemporalMysqlLifecycle extends CoverageTemporalLifecycle
{
    protected static $_temporal=['mysql_timestamp'=>true];
}
class CoverageTemporalArchiveVeto extends CoverageTemporalLifecycle
{
    public function overwrite($cascade=null,$use_transaction=false){return $this->title==='veto' ? false : parent::overwrite($cascade,$use_transaction);}
}
class CoverageTemporalUpdateVeto extends CoverageTemporalLifecycle
{
    public function update(){return $this->title==='veto' ? false : parent::update();}
}
class CoverageTemporalDeleteVetoGraph extends CoverageTemporalLifecycle
{
    protected static $_has_many=['children'=>['model_to'=>CoverageRelationProtectedComment::class,'key_from'=>'id','key_to'=>'article_id','cascade_delete'=>true]];
}

final class SoftTemporalLifecycleCoverageTest extends ModelQueryLifecycleTestCase
{
    public function testTemporalUpdatePolicyVetoPreservesTheActiveRowAndDirtyState(): void
    {
        $model=CoverageTemporalUpdateVeto::find(1);$max=$model->temporal_end;$model->title='veto';
        self::assertFalse($model->delete(false,true));self::assertSame($max,$model->temporal_end);self::assertFalse($model->frozen());self::assertTrue($model->is_changed('title'));
        self::assertSame('parent',DB::select('title')->from('coverage_temporal_lifecycle')->where('id',1)->execute($this->connection)->get('title'));
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('legacyHydrationModels')]
    public function testLegacyTemporalHydrationReportsItsUnsupportedParentApi(string $model): void
    {
        $query=CoverageTemporalLifecycle::query();$row=['id'=>1,'title'=>'parent'];
        $query->set_temporal_properties(100,'temporal_end','temporal_start');
        $this->expectException(Error::class);$this->expectExceptionMessage('Call to undefined method Orm\\Query::hydrate()');
        // This public legacy entry point predates Query::process_row. Keep its
        // existing failure explicit; regular temporal query hydration is tested separately.
        $query->hydrate($row,[],new stdClass(),$model,[],['id']);
    }
    public static function legacyHydrationModels(): array {return [[CoverageTemporalLifecycle::class],[CoverageLifecycleArticle::class]];}
    public function testSoftRestoreCanSkipRelationsAndPropagatesChildPolicyFailures(): void
    {
        $parent=CoverageSoftGraph::find(1);self::assertTrue($parent->restore(false));
        DB::update('coverage_soft_lifecycle')->set(['title'=>'veto','deleted_at'=>'123'])->where('id',2)->execute($this->connection);
        $parent=CoverageSoftVetoGraph::find(1);self::assertFalse($parent->restore(true));self::assertFalse($parent->frozen());self::assertTrue(CoverageSoftVeto::get_filter_status());
    }
    public function testSoftRestoreRestoresTimestampWhenTheSavePolicyThrows(): void
    {
        $model=CoverageSoftThrowing::deleted(3);$model->title='blocked';
        try{$model->restore(false);self::fail('Save policy failure must propagate');}
        catch(DomainException $error){self::assertSame('Restoration blocked by model policy',$error->getMessage());self::assertSame('123',$model->deleted_at);self::assertFalse($model->frozen());}
    }
    public function testTemporalCascadeDeleteVetoRestoresParentAndTransactionState(): void
    {
        require_once __DIR__.'/RelationPersistenceCoverageTest.php';
        DB::update('coverage_lifecycle_comments')->set(['body'=>'protected'])->where('id',1)->execute($this->connection);
        $parent=CoverageTemporalDeleteVetoGraph::find(1);$max=$parent->temporal_end;
        self::assertFalse($parent->delete(true,true));self::assertSame($max,$parent->temporal_end);self::assertFalse($parent->frozen());
        self::assertSame('parent',CoverageTemporalDeleteVetoGraph::find(1)->title);
        self::assertSame($parent,$parent->delete(false,true));self::assertNotNull(CoverageLifecycleComment::find(1));
    }
    protected function setUp(): void
    {
        parent::setUp();
        $this->db->query(DB::UPDATE,'CREATE TABLE coverage_soft_lifecycle (id INTEGER PRIMARY KEY,title TEXT,parent_id INTEGER,deleted_at TEXT)',false);
        $this->db->query(DB::INSERT,"INSERT INTO coverage_soft_lifecycle VALUES (1,'parent',NULL,NULL),(2,'child',1,NULL),(3,'deleted',1,123)",false);
        $this->db->query(DB::UPDATE,'CREATE TABLE coverage_temporal_lifecycle (id INTEGER,title TEXT,parent_id INTEGER,temporal_start,temporal_end,PRIMARY KEY(id,temporal_start,temporal_end))',false);
        $max=CoverageTemporalLifecycle::temporal_property('max_timestamp');
        $this->db->query(DB::INSERT,"INSERT INTO coverage_temporal_lifecycle VALUES (1,'parent',NULL,100,$max),(2,'child',1,100,$max)",false);
    }
    public function testSoftMetadataAliasesAndAggregatesRespectTheFilter(): void
    {
        self::assertSame([],CoverageSoftLifecycle::soft_delete_properties());self::assertSame([],CoverageSoftLifecycle::soft_delete_properties());
        self::assertSame(1,CoverageSoftLifecycle::query()->min('id'));self::assertSame(2,CoverageSoftLifecycle::query()->max('id'));
        self::assertCount(1,CoverageSoftLifecycle::find_deleted());self::assertSame('deleted',CoverageSoftLifecycle::find_deleted(3)->title);
        self::assertSame('parent',CoverageSoftLifecycle::find_by_title('parent')->title);
        self::assertSame(2,CoverageSoftLifecycle::query()->count());
    }
    public function testSoftRestoreCascadesThroughCollectionsAndSingularRelations(): void
    {
        $parent=CoverageSoftGraph::find(1);self::assertSame($parent,$parent->delete());
        self::assertNull(CoverageSoftGraph::find(1));
        $parent=CoverageSoftGraph::deleted(1);
        self::assertTrue($parent->restore(['children','child']));
        self::assertNull($parent->deleted_at);self::assertSame(3,CoverageSoftLifecycle::count());
        self::assertTrue(CoverageSoftLifecycle::get_filter_status());
        self::assertSame($parent,$parent->delete(false));$parent=CoverageSoftGraph::deleted(1);self::assertTrue($parent->undelete());
    }
    public function testSoftRestoreRejectsNewFrozenAndIncompatibleRelations(): void
    {
        self::assertFalse(CoverageSoftLifecycle::forge()->restore());
        $parent=CoverageSoftPlainGraph::find(1);$parent->freeze();self::assertFalse($parent->restore());$parent->unfreeze();
        $this->expectException(Orm\RelationNotSoft::class);$parent->restore(true);
    }
    public function testSoftDeleteRejectsCascadingIntoAnOrdinaryModel(): void
    {
        $this->expectException(Orm\RelationNotSoft::class);CoverageSoftPlainGraph::find(1)->delete(true);
    }
    public function testSoftRestoreFailureRetainsTheDeletedTimestamp(): void
    {
        $model=CoverageSoftVeto::deleted(3);$model->title='veto';self::assertFalse($model->restore());self::assertSame('123',$model->deleted_at);
    }
    public function testSoftMysqlTimestampDeletionAndPermanentPurgeUseTheirDifferentPaths(): void
    {
        $model=CoverageSoftMysqlLifecycle::find(1);self::assertSame($model,$model->delete(false));self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} /',$model->deleted_at);
        $model=CoverageSoftMysqlLifecycle::deleted(1);self::assertSame($model,$model->purge(false));self::assertNull(CoverageSoftMysqlLifecycle::deleted(1));
    }
    public function testSoftEagerJoinFiltersDeletedChildren(): void
    {
        $parent=CoverageSoftGraph::query()->related('children')->where('id',1)->get_one();
        self::assertCount(1,$parent->children);self::assertSame('child',reset($parent->children)->title);
    }
    public function testTemporalMetadataInitializationFrozenGuardsAndUnchangedSave(): void
    {
        CoverageTemporalLifecycle::_init();self::assertSame(CoverageTemporalLifecycle::temporal_properties(),CoverageTemporalLifecycle::temporal_properties());
        self::assertFalse(CoverageTemporalLifecycle::forge()->delete());$model=CoverageTemporalLifecycle::find(1);$model->freeze();self::assertFalse($model->save());self::assertFalse($model->delete());$model->unfreeze();self::assertTrue($model->save());
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidTemporalKeys')]
    public function testTemporalFindRejectsInvalidPublicArguments($id,$options,string $exception): void
    {
        $this->expectException($exception);CoverageTemporalLifecycle::find($id,$options);
    }
    public static function invalidTemporalKeys(): array {return [[1,'invalid',FuelException::class],[['other'=>1],null,InvalidArgumentException::class],[[new stdClass()],null,InvalidArgumentException::class]];}
    public function testTemporalArchiveVetoRestoresTheModelAndRollsBackTheTransaction(): void
    {
        DB::update('coverage_temporal_lifecycle')->set(['title'=>'veto'])->where('id',1)->execute($this->connection);
        $model=CoverageTemporalArchiveVeto::find(1);$model->title='changed';self::assertFalse($model->save(false,true));
        self::assertSame('changed',$model->title);self::assertTrue($model->is_changed());self::assertFalse($model->frozen());
        self::assertSame('veto',DB::select('title')->from('coverage_temporal_lifecycle')->where('id',1)->execute($this->connection)->get('title'));
    }
    public function testTemporalMysqlTimestampsAreUsedForSaveDeleteAndRestore(): void
    {
        $model=CoverageTemporalMysqlLifecycle::forge(['id'=>3,'title'=>'dated']);self::assertTrue($model->save());
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} /',$model->temporal_start);
        self::assertSame($model,$model->delete());self::assertTrue($model->restore());
    }
}
