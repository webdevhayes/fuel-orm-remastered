<?php
require_once __DIR__.'/ModelQueryLifecycleCoverageTest.php';

use PHPUnit\Framework\Attributes\DataProvider;

class CoverageRelationCompositeSource extends Orm\Model
{
    protected static $_table_name='coverage_relation_composite_sources';
    protected static $_properties=['id','category_id','category_tenant','title'];
    protected static $_belongs_to=['category'=>['model_to'=>CoverageLifecycleCompositeParent::class,'key_from'=>['category_id','category_tenant'],'key_to'=>['id','tenant'],'cascade_save'=>false]];
}
class CoverageRelationNaturalOwner extends Orm\Model
{
    protected static $_table_name='coverage_relation_natural_owners';
    protected static $_properties=['id','code','title'];
}
class CoverageRelationNaturalSource extends Orm\Model
{
    protected static $_table_name='coverage_relation_natural_sources';
    protected static $_properties=['id','owner_code','title'];
    protected static $_belongs_to=['owner'=>['model_to'=>CoverageRelationNaturalOwner::class,'key_from'=>'owner_code','key_to'=>'code','cascade_save'=>false]];
}
class CoverageRelationReorderedSource extends Orm\Model
{
    protected static $_table_name='coverage_relation_reordered_sources';
    protected static $_properties=['id','owner_id','owner_tenant','title'];
    protected static $_belongs_to=['owner'=>['model_to'=>CoverageLifecycleCompositeParent::class,'key_from'=>['owner_tenant','owner_id'],'key_to'=>['tenant','id'],'cascade_save'=>false]];
}
class CoverageRelationProtectedComment extends CoverageLifecycleComment
{
    public function save($cascade=null,$use_transaction=false) {return $this->body==='protected' ? false : parent::save($cascade,$use_transaction);}
    public function delete($cascade=null,$use_transaction=false) {return $this->body==='protected' ? false : parent::delete($cascade,$use_transaction);}
}
class CoverageRelationProtectedProfile extends CoverageLifecycleProfile
{
    public function save($cascade=null,$use_transaction=false) {return $this->bio==='protected' ? false : parent::save($cascade,$use_transaction);}
    public function delete($cascade=null,$use_transaction=false) {return $this->bio==='protected' ? false : parent::delete($cascade,$use_transaction);}
}
class CoverageRelationProtectedTag extends CoverageLifecycleTag
{
    public function delete($cascade=null,$use_transaction=false) {return $this->name==='protected' ? false : parent::delete($cascade,$use_transaction);}
}
class CoverageRelationPolicyParent extends CoverageLifecycleArticle
{
    protected static $_has_many=['comments'=>['model_to'=>CoverageRelationProtectedComment::class,'key_from'=>'id','key_to'=>'article_id']];
    protected static $_has_one=['profile'=>['model_to'=>CoverageRelationProtectedProfile::class,'key_from'=>'id','key_to'=>'article_id']];
    protected static $_many_many=['tags'=>['model_to'=>CoverageRelationProtectedTag::class,'key_from'=>'id','key_to'=>'id','table_through'=>'coverage_lifecycle_article_tags','key_through_from'=>'article_id','key_through_to'=>'tag_id']];
}
// Applications may opt out of Model's mutation lock and apply their own save policy.
class CoverageRelationWritableParent extends CoverageLifecycleArticle
{
    public function freeze() {}
    public function save($cascade=null,$use_transaction=false){return $this->title==='protected' ? false : parent::save($cascade,$use_transaction);}
}
class CoverageRelationRestrictedLinks extends Orm\ManyMany
{
    public function delete_related($model_from){return false;}
}
class CoverageRelationDeleteFailureTransport extends Database_SQLite_Connection
{
    public static function open($name,array $config){return new static($name,$config);}
    public function query($type,$sql,$as_object,$caching=null)
    {
        if($type===DB::DELETE && str_contains($sql,'coverage_denied_links'))return false;
        return parent::query($type,$sql,$as_object,$caching);
    }
}
class CoverageRelationTransportParent extends CoverageLifecycleArticle
{
    protected static $_connection=null;
    protected static $_write_connection=null;
}

final class RelationPersistenceCoverageTest extends ModelQueryLifecycleTestCase
{
    public function testBelongsToNaturalTargetKeysRemainStableAndRefreshByTheConfiguredKey(): void
    {
        $this->db->query(DB::UPDATE,'CREATE TABLE coverage_relation_natural_owners (id INTEGER PRIMARY KEY,code TEXT UNIQUE,title TEXT)',false);
        $this->db->query(DB::UPDATE,'CREATE TABLE coverage_relation_natural_sources (id INTEGER PRIMARY KEY,owner_code TEXT,title TEXT)',false);
        $this->db->query(DB::INSERT,"INSERT INTO coverage_relation_natural_owners VALUES (1,'ABC','first owner'),(2,'DEF','second owner'),(3,'0','zero owner')",false);
        $this->db->query(DB::INSERT,"INSERT INTO coverage_relation_natural_sources VALUES (1,'ABC','source')",false);
        $source=CoverageRelationNaturalSource::find(1);self::assertSame('first owner',$source->owner->title);
        self::assertTrue($source->save());self::assertSame('ABC',$source->owner_code);
        $source->owner_code='DEF';self::assertTrue($source->save());self::assertSame(2,$source->owner->id);
        $source->owner_code='0';self::assertTrue($source->save());self::assertSame('zero owner',$source->owner->title);
        $source->owner_code='ABC';$source->owner=CoverageRelationNaturalOwner::find(2);self::assertTrue($source->save());self::assertSame('DEF',$source->owner_code);
        $source->owner_code='missing';
        try{$source->save(null,true);self::fail('A missing configured target key must fail');}
        catch(FuelException $error){self::assertStringContainsString('wasn\'t found',$error->getMessage());}
        self::assertFalse($source->frozen());self::assertTrue($source->is_changed('owner_code'));
        self::assertSame('DEF',DB::select('owner_code')->from('coverage_relation_natural_sources')->where('id',1)->execute($this->connection)->get('owner_code'));
        $source->owner_code=null;self::assertTrue($source->save());self::assertNull($source->owner);
    }
    public function testBelongsToCompositeTargetKeyOrderCanDifferFromThePrimaryKeyOrder(): void
    {
        $this->db->query(DB::UPDATE,'CREATE TABLE coverage_relation_reordered_sources (id INTEGER PRIMARY KEY,owner_id INTEGER,owner_tenant INTEGER,title TEXT)',false);
        $this->db->query(DB::INSERT,"INSERT INTO coverage_relation_reordered_sources VALUES (1,1,10,'source')",false);
        $source=CoverageRelationReorderedSource::find(1);self::assertSame('linked',$source->owner->title);
        self::assertTrue($source->save());
        $source->owner_id=2;self::assertTrue($source->save());self::assertSame('unlinked',$source->owner->title);
        $source->owner_id=1;$source->owner_tenant=20;self::assertTrue($source->save());self::assertSame('other tenant',$source->owner->title);
    }
    public function testJunctionDeleteTransportFailureIsReturnedWithoutRemovingLinks(): void
    {
        $name='coverage-links-failure-'.bin2hex(random_bytes(4));
        $db=CoverageRelationDeleteFailureTransport::open($name,['type'=>'sqlite','connection'=>['dsn'=>'sqlite::memory:'],'identifier'=>'"','charset'=>null,'profiling'=>false]);
        Database_Connection::$instances[$name]=$db;CoverageRelationTransportParent::set_connection($name);CoverageRelationTransportParent::set_write_connection($name);
        try{
            $db->query(DB::UPDATE,'CREATE TABLE coverage_denied_links (article_id INTEGER,tag_id INTEGER)',false);
            $db->query(DB::INSERT,'INSERT INTO coverage_denied_links VALUES (1,1)',false);
            $parent=CoverageRelationTransportParent::forge(['id'=>1,'title'=>'parent'],false);
            $relation=new Orm\ManyMany(CoverageRelationTransportParent::class,'tags',['model_to'=>CoverageLifecycleTag::class,'key_from'=>'id','key_to'=>'id','table_through'=>'coverage_denied_links','key_through_from'=>'article_id','key_through_to'=>'tag_id']);
            self::assertFalse($relation->save($parent,[],['1'],true,false));
            self::assertSame(1,$db->query(DB::SELECT,'SELECT * FROM coverage_denied_links',false)->count());
        }finally{$db->disconnect();unset(Database_Connection::$instances[$name]);CoverageRelationTransportParent::set_connection(null);CoverageRelationTransportParent::set_write_connection(null);}
    }
    public function testWritableParentPolicyCanRejectSavingAMovedChild(): void
    {
        $parent=CoverageRelationWritableParent::find(1);$children=$parent->comments;$children[1]->article_id=2;$parent->title='protected';
        self::assertFalse(CoverageRelationWritableParent::relations('comments')->save($parent,$children,['1','2'],true,false));
        self::assertFalse($parent->frozen());self::assertSame(1,DB::select('article_id')->from('coverage_lifecycle_comments')->where('id',1)->execute($this->connection)->get('article_id'));
    }
    public function testCollectionValuesMustContainModelsAndInferredJunctionNamesAreStable(): void
    {
        $relation=new Orm\ManyMany(CoverageLifecycleArticle::class,'tags',['model_to'=>CoverageLifecycleTag::class]);
        $names=[CoverageLifecycleArticle::class,CoverageLifecycleTag::class];natcasesort($names);$names=array_values($names);
        self::assertSame(Inflector::tableize($names[0]).'_'.Inflector::tableize($names[1]),$relation->table_through);
        $this->expectException(FuelException::class);$relation->save(CoverageLifecycleArticle::find(1),[CoverageLifecycleComment::find(1)],[],true,false);
    }
    public function testCustomJunctionDeletePolicyStopsParentRelationDeletion(): void
    {
        $relation=$this->relation(CoverageRelationRestrictedLinks::class,'tags',CoverageLifecycleTag::class,'id','id');
        self::assertFalse($relation->delete(CoverageLifecycleArticle::find(1),true,false));
        self::assertSame(2,DB::select()->from('coverage_lifecycle_article_tags')->where('article_id',1)->execute($this->connection)->count());
    }
    public function testDecouplingPoliciesCanRejectDeletingTheirParentsRelations(): void
    {
        foreach([[Orm\HasMany::class,'comments',CoverageRelationProtectedComment::class,'coverage_lifecycle_comments','body'],[Orm\HasOne::class,'profile',CoverageRelationProtectedProfile::class,'coverage_lifecycle_profiles','bio']] as [$type,$name,$target,$table,$field]){
            DB::update($table)->set([$field=>'protected'])->where('id',1)->execute($this->connection);
            $parent=CoverageRelationPolicyParent::find(1);$parent->unfreeze();
            $relation=$this->relation($type,$name,$target,'id','article_id');
            self::assertFalse($relation->delete($parent,true,false));
            self::assertSame(1,DB::select('article_id')->from($table)->where('id',1)->execute($this->connection)->get('article_id'));
        }
    }
    #[DataProvider('relationTypes')]
    public function testSaveRejectsInvalidRelationshipValues(string $type,string $name,string $target,string $from,string $to): void
    {
        $relation=$this->relation($type,$name,$target,$from,$to);$parent=CoverageLifecycleArticle::find(1);
        $this->expectException(FuelException::class);
        $relation->save($parent,'invalid',null,$name!=='category',false);
    }
    public function testRemovedChildrenAreDetachedAndMovedChildrenLeaveTheLoadedCollection(): void
    {
        $parent=CoverageLifecycleArticle::find(1);$children=$parent->comments;
        $parent->comments=[];self::assertTrue($parent->save());
        foreach($children as $child)self::assertNull($child->article_id);
        self::assertNull(CoverageLifecycleComment::find(1)->article_id);
        $parent=CoverageLifecycleArticle::find(2);$child=reset($parent->comments);$child->article_id=3;
        self::assertTrue($parent->save());self::assertSame([],$parent->comments);
    }
    public function testReplacingAndClearingHasOneDetachesItsPreviousModel(): void
    {
        $parent=CoverageLifecycleArticle::find(1);$old=$parent->profile;
        $parent->profile=CoverageLifecycleProfile::forge(['bio'=>'replacement']);self::assertTrue($parent->save());
        self::assertNull($old->article_id);self::assertSame('replacement',$parent->profile->bio);
        $current=$parent->profile;$current->article_id=2;self::assertTrue($parent->save());self::assertNull($parent->profile);
    }
    public function testFrozenPreviousHasOneIsDetachedWithoutPersistingIt(): void
    {
        $parent=CoverageLifecycleArticle::find(1);$old=$parent->profile;$old->freeze();
        $relation=CoverageLifecycleArticle::relations('profile');$relation->save($parent,null,'1',true,false);
        self::assertTrue($old->frozen());self::assertNull($old->article_id);
        self::assertSame(1,$this->db->query(DB::SELECT,'SELECT article_id FROM coverage_lifecycle_profiles WHERE id=1',false)->get('article_id'));
    }
    public function testReassigningAnAlreadyMovedHasOneDoesNotEraseItsNewForeignKey(): void
    {
        $parent=CoverageLifecycleArticle::find(1);$old=$parent->profile;$old->article_id=2;
        CoverageLifecycleArticle::relations('profile')->save($parent,null,'1',true,false);
        self::assertSame(2,$old->article_id);
    }
    public function testManyManySaveDefersUntilTheParentHasBeenSaved(): void
    {
        $parent=CoverageLifecycleArticle::forge(['title'=>'unsaved']);$before=DB::$query_count;
        self::assertNull(CoverageLifecycleArticle::relations('tags')->save($parent,null,null,false,false));self::assertSame($before,DB::$query_count);
    }
    public function testManyManyRekeysAssignedTargetsAndPreservesTheirOrder(): void
    {
        $parent=CoverageLifecycleArticle::find(1);$tag=CoverageLifecycleTag::find(2);$parent->tags=['chosen'=>$tag];
        self::assertTrue($parent->save());self::assertSame([2],array_keys($parent->tags));
        $rows=CoverageLifecycleArticle::query()->related('tags',['order_by'=>['name'=>'DESC','coverage_lifecycle_article_tags.tag_id'=>'ASC']])->where('id',1)->get();
        self::assertSame('blue',reset($rows)->tags[2]->name);
    }
    public function testDatabaseIgnoredJunctionInsertionReportsFailure(): void
    {
        $this->db->query(DB::UPDATE,'CREATE TRIGGER coverage_refuse_junction BEFORE INSERT ON coverage_lifecycle_article_tags BEGIN SELECT RAISE(IGNORE); END',false);
        $parent=CoverageLifecycleArticle::find(3);$parent->tags=[CoverageLifecycleTag::find(1)];
        self::assertFalse($parent->save());self::assertSame(0,DB::select()->from('coverage_lifecycle_article_tags')->where('article_id',3)->execute($this->connection)->count());
    }
    public function testCustomChildSavePoliciesPropagateFailureWithoutDeletingRows(): void
    {
        foreach([[Orm\HasMany::class,'comments',CoverageRelationProtectedComment::class,'coverage_lifecycle_comments','body'],[Orm\HasOne::class,'profile',CoverageRelationProtectedProfile::class,'coverage_lifecycle_profiles','bio']] as [$type,$name,$target,$table,$field]){
            DB::update($table)->set([$field=>'protected'])->where('id',1)->execute($this->connection);
            $parent=CoverageLifecycleArticle::find(1);$child=$target::find(1);
            $relation=$this->relation($type,$name,$target,'id','article_id');
            $models=$name==='comments'?[]:null;$original=$name==='comments'?['1']:'1';
            self::assertFalse($relation->save($parent,$models,$original,true,false));
            self::assertSame(1,DB::select('article_id')->from($table)->where('id',1)->execute($this->connection)->get('article_id'));
        }
    }
    public function testCustomRelatedDeletePoliciesPropagateFailureForAllCollectionTypes(): void
    {
        foreach([[Orm\HasMany::class,'comments',CoverageRelationProtectedComment::class,'coverage_lifecycle_comments','body','article_id'],[Orm\HasOne::class,'profile',CoverageRelationProtectedProfile::class,'coverage_lifecycle_profiles','bio','article_id'],[Orm\ManyMany::class,'tags',CoverageRelationProtectedTag::class,'coverage_lifecycle_tags','name','id']] as [$type,$name,$target,$table,$field,$to]){
            DB::update($table)->set([$field=>'protected'])->where('id',1)->execute($this->connection);
            $parent=CoverageRelationPolicyParent::find(1);$parent->unfreeze();$relation=$this->relation($type,$name,$target,'id',$to);
            // Use the model's public relation assignment so deletion observes the extension's policy.
            $parent->$name=$name==='profile'?$target::find(1):[$target::find(1)];
            self::assertFalse($relation->delete($parent,true,true));
            self::assertNotNull($target::find(1));
        }
    }
    public static function relationTypes(): array
    {
        return [
            'belongs to'=>[Orm\BelongsTo::class,'category',CoverageLifecycleCategory::class,'category_id','id'],
            'has one'=>[Orm\HasOne::class,'profile',CoverageLifecycleProfile::class,'id','article_id'],
            'has many'=>[Orm\HasMany::class,'comments',CoverageLifecycleComment::class,'id','article_id'],
            'many many'=>[Orm\ManyMany::class,'tags',CoverageLifecycleTag::class,'id','id'],
        ];
    }
    private function relation(string $type,string $name,string $target,string $from,string $to,array $extra=[]): Orm\Relation
    {
        return new $type(CoverageLifecycleArticle::class,$name,$extra+['model_to'=>$target,'key_from'=>$from,'key_to'=>$to,'table_through'=>'coverage_lifecycle_article_tags','key_through_from'=>'article_id','key_through_to'=>'tag_id']);
    }
    #[DataProvider('relationTypes')]
    public function testRestrictiveRelationsRefuseToDeleteAReferencedParent(string $type,string $name,string $target,string $from,string $to): void
    {
        $relation=$this->relation($type,$name,$target,$from,$to,['constraint'=>Orm\Relation::CONSTRAINT_RESTRICT]);
        $article=CoverageLifecycleArticle::find(1);
        try { $relation->delete($article,false,null);self::fail('A referenced parent must not pass a restrictive delete'); }
        catch (Orm\DeleteConstraintViolation $error) {self::assertSame($name,$error->getMessage());}
        self::assertSame(4,CoverageLifecycleArticle::count());
    }
    #[DataProvider('relationTypes')]
    public function testCascadeConstraintDeletesTheRealRelatedRecords(string $type,string $name,string $target,string $from,string $to): void
    {
        $relation=$this->relation($type,$name,$target,$from,$to,['constraint'=>Orm\Relation::CONSTRAINT_CASCADE]);
        $article=CoverageLifecycleArticle::find(1);$before=$target::count();
        $related=$relation->get($article);$expectedRemoved=is_array($related)?count($related):1;
        $relation->delete($article,false,null);
        DB::delete('coverage_lifecycle_articles')->where('id',1)->execute($this->connection);
        self::assertNotFalse($relation->delete($article,true,null));
        self::assertSame($before-$expectedRemoved,$target::count());
    }
    #[DataProvider('relationTypes')]
    public function testDefaultConstraintRetainsTargetsAfterParentDeletion(string $type,string $name,string $target,string $from,string $to): void
    {
        $relation=$this->relation($type,$name,$target,$from,$to,['constraint'=>Orm\Relation::CONSTRAINT_SETDEFAULT]);
        $article=CoverageLifecycleArticle::find(1);$before=$target::count();
        $relation->delete($article,false,null);
        DB::delete('coverage_lifecycle_articles')->where('id',1)->execute($this->connection);
        self::assertNotFalse($relation->delete($article,true,null));
        self::assertSame($before,$target::count());
        if($name==='comments')self::assertNull(CoverageLifecycleComment::find(1)->article_id);
        if($name==='profile')self::assertNull(CoverageLifecycleProfile::find(1)->article_id);
        if($name==='tags')self::assertSame(0,(int)DB::select(DB::expr('COUNT(*) AS total'))->from('coverage_lifecycle_article_tags')->where('article_id',1)->execute($this->connection)->get('total'));
    }
    #[DataProvider('relationTypes')]
    public function testMissingTargetsAndPropertyNameCollisionsAreRejected(string $type,string $name,string $target,string $from,string $to): void
    {
        try { $this->relation($type,'title',$target,$from,$to);self::fail('A scalar property cannot also name a relation'); }
        catch (FuelException $error) {self::assertStringContainsString('both a property',$error->getMessage());}
        $this->expectException(FuelException::class);
        $this->expectExceptionMessage('Related model not found');
        $this->relation($type,$name,'MissingCoverageRelationModel',$from,$to);
    }
    #[DataProvider('relationTypes')]
    public function testRelationJoinsNormalizeStringAndTwoPartConditions(string $type,string $name,string $target,string $from,string $to): void
    {
        $field=match($name){'category','tags'=>'name','profile'=>'bio',default=>'body'};
        $value=match($name){'category'=>'News','tags'=>'red','profile'=>'About Alpha',default=>'first'};
        foreach ([[$field=>$value],[[$field,$value]],[[$field,'=',$value]]] as $conditions) {
            $row=CoverageLifecycleArticle::query()->related($name,['join_on'=>$conditions])->where('id',1)->from_cache(false)->get_one();
            $related=$row->$name;
            if(is_array($related)){self::assertCount(1,$related);$related=reset($related);}
            self::assertSame($value,$related->$field);
        }
    }
    public function testRelationMetadataRejectsUnknownAndInternalProperties(): void
    {
        $relation=CoverageLifecycleArticle::relations('comments');
        foreach(['unknown','_private'] as $property){
            try{$relation->$property;self::fail('Internal or nonexistent metadata must not leak');}
            catch(FuelException $error){self::assertStringContainsString('Invalid relation property',$error->getMessage());}
        }
    }
    public function testUnsavedModelsReturnEmptyRelatedCollectionsWithoutAQuery(): void
    {
        $new=CoverageLifecycleArticle::forge();$before=DB::$query_count;
        self::assertSame([],$new->comments);self::assertSame([],$new->tags);self::assertNull($new->profile);self::assertNull($new->category);
        self::assertSame($before,DB::$query_count);
    }
    public function testLazyRelationshipOrderingSupportsIndexedAndNamedConditions(): void
    {
        $article=CoverageLifecycleArticle::find(1);
        $comments=$article->get('comments',['order_by'=>['body'=>'DESC','id']]);
        self::assertSame(['second','first'],array_map(static fn($comment)=>$comment->body,array_values($comments)));
        $tags=$article->get('tags',['order_by'=>['coverage_lifecycle_article_tags.tag_id'=>'DESC','name']]);
        self::assertSame(['blue','red'],array_map(static fn($tag)=>$tag->name,array_values($tags)));
    }
    public function testChangingABelongsToForeignKeyReloadsItsCachedRelatedModel(): void
    {
        $article=CoverageLifecycleArticle::find(1);
        self::assertSame('News',$article->category->name);
        $article->category_id=2;self::assertTrue($article->save());
        self::assertSame('Reviews',$article->category->name);
        $article->category_id=null;self::assertTrue($article->save());
        self::assertNull($article->category);
    }
    public function testCompositeAndZeroForeignKeysRefreshAndExplicitObjectAssignmentStillWins(): void
    {
        $this->db->query(DB::UPDATE,'CREATE TABLE coverage_relation_composite_sources (id INTEGER PRIMARY KEY,category_id INTEGER,category_tenant INTEGER,title TEXT)',false);
        $this->db->query(DB::INSERT,"INSERT INTO coverage_relation_composite_sources VALUES (1,1,10,'source')",false);
        $this->db->query(DB::INSERT,"INSERT INTO coverage_lifecycle_composite VALUES (0,0,'zero key')",false);
        $source=CoverageRelationCompositeSource::find(1);
        self::assertSame('linked',$source->category->title);
        $source->category_tenant=20;self::assertTrue($source->save());self::assertSame('other tenant',$source->category->title);
        $source->category_id=0;$source->category_tenant=0;self::assertTrue($source->save());self::assertSame('zero key',$source->category->title);
        $source->category=CoverageLifecycleCompositeParent::find([2,10]);
        self::assertTrue($source->save());self::assertSame([2,10],[$source->category_id,$source->category_tenant]);
        $source->category_id=null;$source->category_tenant=null;self::assertTrue($source->save());self::assertNull($source->category);
    }
    public function testMissingForeignKeyTargetKeepsDirtyStateAndStoredRowUnchanged(): void
    {
        $article=CoverageLifecycleArticle::find(1);self::assertSame('News',$article->category->name);
        $article->category_id=999;
        try { $article->save(null,true);self::fail('An unknown target must not silently keep a stale cached relationship'); }
        catch (FuelException $error) {self::assertStringContainsString('wasn\'t found',$error->getMessage());}
        self::assertFalse($article->frozen());self::assertTrue($article->is_changed('category_id'));
        self::assertSame(999,$article->category_id);
        self::assertSame(1,$this->db->query(DB::SELECT,'SELECT category_id FROM coverage_lifecycle_articles WHERE id=1',false)->get('category_id'));
    }
}
