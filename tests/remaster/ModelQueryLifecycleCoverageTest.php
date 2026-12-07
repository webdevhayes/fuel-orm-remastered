<?php
use PHPUnit\Framework\TestCase;

class CoverageLifecycleArticle extends Orm\Model
{
    protected static $_table_name='coverage_lifecycle_articles';
    protected static $_properties=['id'=>['data_type'=>'int'],'title'=>['default'=>'Untitled'],'category_id','score'=>['default'=>0],'secret'];
    protected static $_to_array_exclude=['secret'];
    protected static $_property_map=['title'=>'headline'];
    protected static $_views=['public'=>['view'=>'coverage_lifecycle_public','columns'=>['caption']]];
    protected static $_has_many=['comments'=>['model_to'=>CoverageLifecycleComment::class,'key_from'=>'id','key_to'=>'article_id','cascade_save'=>true],'attributes'=>['model_to'=>CoverageLifecycleAttribute::class,'key_from'=>'id','key_to'=>'article_id','cascade_save'=>true]];
    protected static $_has_one=['profile'=>['model_to'=>CoverageLifecycleProfile::class,'key_from'=>'id','key_to'=>'article_id','cascade_save'=>true]];
    protected static $_belongs_to=['category'=>['model_to'=>CoverageLifecycleCategory::class,'key_from'=>'category_id','key_to'=>'id']];
    protected static $_many_many=['tags'=>['model_to'=>CoverageLifecycleTag::class,'key_from'=>'id','key_to'=>'id','table_through'=>'coverage_lifecycle_article_tags','key_through_from'=>'article_id','key_through_to'=>'tag_id']];
}
class CoverageLifecycleComment extends Orm\Model
{
    protected static $_table_name='coverage_lifecycle_comments';
    protected static $_properties=['id','article_id','body'];
    protected static $_belongs_to=['article'=>['model_to'=>CoverageLifecycleArticle::class,'key_from'=>'article_id','key_to'=>'id']];
}
class CoverageLifecycleProfile extends Orm\Model
{
    protected static $_table_name='coverage_lifecycle_profiles';
    protected static $_properties=['id','article_id','bio'];
}
class CoverageLifecycleCategory extends Orm\Model
{
    protected static $_table_name='coverage_lifecycle_categories';
    protected static $_properties=['id','name'];
    protected static $_has_many=['articles'=>['model_to'=>CoverageLifecycleArticle::class,'key_from'=>'id','key_to'=>'category_id']];
}
class CoverageLifecycleTag extends Orm\Model
{
    protected static $_table_name='coverage_lifecycle_tags';
    protected static $_properties=['id','name'];
}
class CoverageLifecycleAttribute extends Orm\Model
{
    protected static $_table_name='coverage_lifecycle_attributes';
    protected static $_properties=['id','article_id','attribute','value'];
}
class CoverageLifecycleEavArticle extends CoverageLifecycleArticle
{
    protected static $_eav=['attributes'];
}
class CoverageLifecycleConditioned extends CoverageLifecycleArticle
{
    protected static $_conditions=['where'=>[['score','>',10]],'order_by'=>['score'=>'DESC']];
}
class CoverageLifecycleSchemaArticle extends Orm\Model
{
    protected static $_table_name='coverage_lifecycle_articles';
}
class CoverageLifecycleBadView extends CoverageLifecycleArticle
{
    protected static $_views=['invalid'=>[]];
}
class CoverageLifecycleObserver extends Orm\Observer
{
    public static array $seen=[];
    public function before_save($model){self::$seen[]=$model->title;}
}
class CoverageLifecycleInferred extends Orm\Model
{
    protected static $_properties=['id','title'];
}
class CoverageLifecycleInvalidPk extends CoverageLifecycleArticle
{
    protected static $_primary_key=['undefined'];
}
class CoverageLifecycleViewModel extends Orm\Model
{
    protected static $_table_name='coverage_lifecycle_public';
    protected static $_table_is_view=true;
    protected static $_views=[];
    protected static $_properties=['id','title','category_id','score','secret','caption'];
}
class CoverageLifecycleMissingEav extends CoverageLifecycleArticle
{
    protected static $_eav=['missing'];
}
class CoverageLifecycleSingularEav extends CoverageLifecycleArticle
{
    protected static $_eav=['profile'];
}
class CoverageLifecycleMissingTable extends Orm\Model
{
    protected static $_table_name='coverage_lifecycle_absent';
}
class CoverageLifecycleMissingConnection extends Orm\Model
{
    protected static $_connection='coverage-lifecycle-unconfigured';
    protected static $_table_name='coverage_lifecycle_articles';
}
class CoverageLifecycleExternalComment extends CoverageLifecycleComment
{
    protected static $_connection='coverage-lifecycle-external';
}
class CoverageLifecycleCrossDatabaseArticle extends CoverageLifecycleArticle
{
    protected static $_has_many=['comments'=>['model_to'=>CoverageLifecycleExternalComment::class,'key_from'=>'id','key_to'=>'article_id']];
}
class CoverageLifecycleShorthand extends Orm\Model
{
    protected static $_table_name='coverage_lifecycle_articles';
    protected static $_properties=['id','title'];
    protected static $_has_many=['coverage_lifecycle_comments'];
}
class Observer_CoverageLifecycleFallback extends Orm\Observer
{
    public static int $calls=0;
    public function after_load($model){self::$calls++;}
}
class CoverageLifecycleFailingObserver extends Orm\Observer
{
    public function before_save($model){throw new RuntimeException('observer refused persistence');}
}
class CoverageLifecycleCompositeParent extends Orm\Model
{
    protected static $_table_name='coverage_lifecycle_composite';
    protected static $_properties=['id','tenant','title'];
    protected static $_primary_key=['id','tenant'];
    protected static $_many_many=['tags'=>['model_to'=>CoverageLifecycleTag::class,'key_from'=>['id','tenant'],'key_to'=>'id','table_through'=>'coverage_lifecycle_composite_tags','key_through_from'=>['article_id','tenant'],'key_through_to'=>'tag_id']];
}
class CoverageLifecycleIndexedObservers extends CoverageLifecycleArticle
{
    protected static $_observers=[CoverageLifecycleObserver::class];
}
class CoverageLifecycleLegacyObservers extends CoverageLifecycleArticle
{
    protected static $_observers=[CoverageLifecycleObserver::class=>'before_save'];
}
class CoverageLifecycleMutableKey extends CoverageLifecycleArticle
{
    protected static $block_set_pks=false;
}
/** An adapter may expose already named columns rather than generated aliases. */
class CoverageLifecyclePlainColumnQuery extends Orm\Query
{
    public function select($add_pks=true){return ['id'=>'t0.id','title'=>'t0.title'];}
}
/** A custom hydrator can return model objects directly to the normal get() loop. */
class CoverageLifecycleHydratedQuery extends Orm\Query
{
    public function process_row($row,$models,&$result)
    {
        parent::process_row($row,$models,$result);
        foreach($result as $key=>$record)if(is_array($record))$result[$key]=CoverageLifecycleArticle::forge($record,false);
    }
}
class CoverageLifecycleExplicitPersistence extends CoverageLifecycleArticle
{
    public function create_record(){return $this->create();}
    public function update_record(){return $this->update();}
}
/** This schema-aware model supports columns added during a long-running job. */
class CoverageLifecycleDynamicSchema extends Orm\Model
{
    protected static $_table_name='coverage_lifecycle_articles';
    public static function properties(){return DB::list_columns(static::table(),null,static::connection());}
    public static function property($key,$default=null){return Arr::get(static::properties(),$key,$default);}
}
class CoverageLifecycleUnavailableFilter extends CoverageLifecycleArticle
{
    protected function _sanitize($field,$value)
    {
        if($field==='title')throw new PhpErrorException('title cannot be compared',E_USER_WARNING);
        return parent::_sanitize($field,$value);
    }
}
/** A relation policy may veto deleting a parent that has a protected comment. */
class CoverageLifecycleGuardedHasMany extends Orm\HasMany
{
    public function delete($model_from,$parent_deleted,$cascade)
    {
        if(!$parent_deleted && CoverageLifecycleComment::query()->where('article_id',$model_from->id)->where('body','protected')->count()>0)return false;
        return parent::delete($model_from,$parent_deleted,$cascade);
    }
}
class CoverageLifecycleGuardedParent extends CoverageLifecycleArticle
{
    protected static $_valid_relations=['has_many'=>'CoverageLifecycleGuardedHasMany'];
    protected static $_has_many=['comments'=>['model_to'=>CoverageLifecycleComment::class,'key_from'=>'id','key_to'=>'article_id']];
}
/** An application can retain dependants while allowing the parent to be deleted. */
class CoverageLifecyclePreservingParent extends CoverageLifecycleArticle
{
    protected static $_valid_relations=['has_many'=>'Orm\\HasMany'];
    protected static $_has_many=['comments'=>['model_to'=>CoverageLifecycleComment::class,'key_from'=>'id','key_to'=>'article_id','cascade_delete'=>true]];
    protected function should_cascade_delete($relation){return false;}
}
/** Locked tags prevent removal of their junction rows. */
class CoverageLifecycleGuardedManyMany extends Orm\ManyMany
{
    public function delete_related($model_from)
    {
        $locked=DB::select(DB::expr('COUNT(*) AS total'))->from([$this->table_through,'links'])
            ->join(['coverage_lifecycle_tags','tags'])->on('tags.id','=','links.tag_id')
            ->where('links.article_id',$model_from->id)->where('tags.name','locked')
            ->execute($model_from::connection(true))->get('total');
        if($locked>0)return false;
        return parent::delete_related($model_from);
    }
}
class CoverageLifecycleGuardedLinks extends CoverageLifecycleArticle
{
    protected static $_valid_relations=['many_many'=>'CoverageLifecycleGuardedManyMany'];
}
/** A transport can report an unsuccessful UPDATE through its affected-row count. */
class CoverageLifecycleFailingTransport extends Database_SQLite_Connection
{
    public static function forgeTransport($name,array $config){return new static($name,$config);}
    public function query($type,$sql,$as_object,$caching=null)
    {
        if($type===DB::UPDATE && str_contains($sql,"'driver-rejected'"))return -1;
        return parent::query($type,$sql,$as_object,$caching);
    }
}
class CoverageLifecycleTransportRecord extends Orm\Model
{
    protected static $_connection=null;
    protected static $_write_connection=null;
    protected static $_table_name='coverage_transport_records';
    protected static $_properties=['id','title'];
    protected static $_observers=[CoverageLifecycleObserver::class=>['events'=>['before_save']]];
}

abstract class ModelQueryLifecycleTestCase extends TestCase
{
    protected Database_Connection $db;
    protected string $connection;
    private mixed $active;
    private mixed $caching;
    private mixed $outputFilter;
    private mixed $modelConnection;
    private mixed $modelWriteConnection;
    protected function setUp(): void
    {
        Orm\Model::flush_cache(null);
        $this->active=Config::get('db.active');
        $this->modelConnection=(new ReflectionProperty(Orm\Model::class,'_connection'))->getValue();
        $this->modelWriteConnection=(new ReflectionProperty(Orm\Model::class,'_write_connection'))->getValue();
        $this->outputFilter=Config::get('security.output_filter');
        Config::set('security.output_filter',['Security::htmlentities']);
        $this->caching=(new ReflectionProperty(Orm\Query::class,'caching'))->getValue();
        $this->connection='model-query-'.bin2hex(random_bytes(5));
        $this->db=Database_Connection::instance($this->connection,['type'=>'pdo','connection'=>['dsn'=>'sqlite::memory:'],'identifier'=>'"','charset'=>null]);
        Config::set('db.active',$this->connection);
        foreach([CoverageLifecycleArticle::class,CoverageLifecycleComment::class,CoverageLifecycleProfile::class,CoverageLifecycleCategory::class,CoverageLifecycleTag::class,CoverageLifecycleAttribute::class,CoverageLifecycleEavArticle::class,CoverageLifecycleConditioned::class,CoverageLifecycleSchemaArticle::class,CoverageLifecycleViewModel::class,CoverageLifecycleMissingEav::class,CoverageLifecycleSingularEav::class] as $class){$class::set_connection($this->connection);$class::set_write_connection($this->connection);}
        foreach([
            'CREATE TABLE coverage_lifecycle_articles (id INTEGER PRIMARY KEY AUTOINCREMENT,title TEXT,category_id INTEGER,score INTEGER,secret TEXT)',
            'CREATE TABLE coverage_lifecycle_comments (id INTEGER PRIMARY KEY AUTOINCREMENT,article_id INTEGER,body TEXT)',
            'CREATE TABLE coverage_lifecycle_profiles (id INTEGER PRIMARY KEY AUTOINCREMENT,article_id INTEGER,bio TEXT)',
            'CREATE TABLE coverage_lifecycle_categories (id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT)',
            'CREATE TABLE coverage_lifecycle_tags (id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT)',
            'CREATE TABLE coverage_lifecycle_article_tags (article_id INTEGER,tag_id INTEGER)',
            'CREATE TABLE coverage_lifecycle_attributes (id INTEGER PRIMARY KEY AUTOINCREMENT,article_id INTEGER,attribute TEXT,value TEXT)',
            'CREATE TABLE coverage_lifecycle_composite (id INTEGER,tenant INTEGER,title TEXT,PRIMARY KEY(id,tenant))',
            'CREATE TABLE coverage_lifecycle_composite_tags (article_id INTEGER,tenant INTEGER,tag_id INTEGER)',
            "CREATE VIEW coverage_lifecycle_public AS SELECT *,title || '!' AS caption FROM coverage_lifecycle_articles",
            "INSERT INTO coverage_lifecycle_articles VALUES (1,'Alpha',1,10,'hidden-a'),(2,'Beta',1,20,'hidden-b'),(3,'Gamma',2,30,'hidden-c'),(4,'Delta',NULL,40,'hidden-d')",
            "INSERT INTO coverage_lifecycle_categories VALUES (1,'News'),(2,'Reviews')",
            "INSERT INTO coverage_lifecycle_comments VALUES (1,1,'first'),(2,1,'second'),(3,2,'third')",
            "INSERT INTO coverage_lifecycle_profiles VALUES (1,1,'About Alpha')",
            "INSERT INTO coverage_lifecycle_tags VALUES (1,'red'),(2,'blue')",
            'INSERT INTO coverage_lifecycle_article_tags VALUES (1,1),(1,2),(2,2)',
            "INSERT INTO coverage_lifecycle_attributes VALUES (1,1,'color','red'),(2,1,'options','a:1:{i:0;s:4:\"bold\";}')",
            "INSERT INTO coverage_lifecycle_composite VALUES (1,10,'linked'),(1,20,'other tenant'),(2,10,'unlinked')",
            'INSERT INTO coverage_lifecycle_composite_tags VALUES (1,10,1)',
        ] as $sql)$this->db->query(DB::UPDATE,$sql,false);
    }
    protected function tearDown(): void
    {
        CoverageLifecycleArticle::unregister_observer(CoverageLifecycleObserver::class);
        (new ReflectionProperty(Orm\Query::class,'caching'))->setValue(null,$this->caching);
        $this->db->disconnect();unset(Database_Connection::$instances[$this->connection]);
        Config::set('db.active',$this->active);Orm\Model::flush_cache(null);
        Config::set('security.output_filter',$this->outputFilter);
        (new ReflectionProperty(Orm\Model::class,'_connection'))->setValue(null,$this->modelConnection);
        (new ReflectionProperty(Orm\Model::class,'_write_connection'))->setValue(null,$this->modelWriteConnection);
    }
    protected function titles(array $rows): array {return array_map(static fn($row)=>$row->title,array_values($rows));}
}

final class ModelQueryLifecycleCoverageTest extends ModelQueryLifecycleTestCase
{
    public function testDynamicFindersComposeAndOrFiltersAndExistingOptions(): void
    {
        self::assertSame('Alpha',CoverageLifecycleArticle::find_by_title('Alpha')->title);
        self::assertSame(['Alpha','Beta'],$this->titles(CoverageLifecycleArticle::find_all_by_category_id(1)));
        self::assertSame(1,CoverageLifecycleArticle::count_by_category_id_and_score(1,20));
        self::assertSame(['Alpha','Gamma'],$this->titles(CoverageLifecycleArticle::find_by('title_or_score','Alpha',30,['order_by'=>['id'=>'ASC']])));
        self::assertSame(['Alpha'],$this->titles(CoverageLifecycleArticle::find_all_by_category_id(1,['where'=>[['score','<',20]]])));
        self::assertSame(['Alpha','Delta'],$this->titles(CoverageLifecycleArticle::find_all_by_title_or_score('Alpha',40,['or_where'=>[['id',4]],'order_by'=>['id'=>'ASC']])));
        self::assertSame('Delta',CoverageLifecycleArticle::find('last')->title);
        self::assertSame('Alpha',CoverageLifecycleArticle::find('first')->title);
        self::assertInstanceOf(Orm\Query::class,CoverageLifecycleArticle::find(null,[]));
        self::assertSame(4,CoverageLifecycleArticle::count());
        self::assertEquals(10,CoverageLifecycleArticle::min('score'));
    }
    public function testUnknownDynamicFinderIsRejected(): void
    {
        $this->expectException(FuelException::class);CoverageLifecycleArticle::unknown_method();
    }
    public function testFindRejectsNonArrayOptions(): void
    {
        $this->expectException(FuelException::class);CoverageLifecycleArticle::find(1,'invalid');
    }
    public function testQueryOptionsNestedConditionsOrderingAndPaginationReachTheDatabase(): void
    {
        $query=Orm\Query::forge(CoverageLifecycleArticle::class,$this->connection,['select'=>['title','score'],'where'=>[['score','>=',10],'or'=>[['title','Alpha'],['title','Beta']]],'order_by'=>[['score','DESC']],'limit'=>1,'offset'=>1,'from_cache'=>false]);
        self::assertSame(['Gamma'],$this->titles($query->get()));
        $query=CoverageLifecycleArticle::query()->where_open()->where('score','<',20)->or_where('title','Beta')->where_close()->or_where_open()->where('title','Gamma')->or_where_close()->order_by(['score']);
        self::assertSame(['Alpha','Beta','Gamma'],$this->titles($query->get()));
        self::assertSame(['Beta'],$this->titles(CoverageLifecycleArticle::query(['rows_limit'=>1,'rows_offset'=>1,'order_by'=>['id'=>'ASC']])->get()));
        self::assertSame('Alpha',CoverageLifecycleArticle::query()->rows_limit(2)->get_one()->title);
        self::assertSame(['Delta','Gamma','Beta'],$this->titles(CoverageLifecycleConditioned::find('all')));
    }
    public function testGroupingAndAllHavingFormsFilterRealAggregates(): void
    {
        $query=CoverageLifecycleArticle::query()->select('category_id')->group_by('category_id')
            ->having_open()->having(['category_id',1])->having_close()
            ->or_having_open()->having('category_id',2)->or_having_close();
        self::assertCount(2,$query->get_query()->execute());
        $query=CoverageLifecycleArticle::query(['select'=>['category_id'],'group_by'=>['category_id']])
            ->and_having_open()->having(['category_id'=>1])->or_having('category_id',2)->and_having_close();
        self::assertCount(2,$query->get_query()->execute());
        self::assertSame(2,CoverageLifecycleArticle::query()->group_by('category_id')->having('category_id',1)->count('id',false));
    }
    public function testMalformedHavingAndWhereConditionsAreRejected(): void
    {
        foreach(['where','having'] as $method){
            try{CoverageLifecycleArticle::query()->$method('id');self::fail('An incomplete condition must be rejected');}
            catch(FuelException $error){self::assertStringContainsString('Invalid param count',$error->getMessage());}
        }
    }
    public function testExpressionSelectsViewsAndColumnFiltersAreHydrated(): void
    {
        $row=CoverageLifecycleArticle::query()->select(['title'=>true,'secret'=>false])->where('id',1)->get_one();
        self::assertSame('Alpha',$row->title);self::assertNull($row->secret);
        $row=CoverageLifecycleArticle::query()->select('*',['rank'=>DB::expr('score + 1')])->order_by('rank','DESC')->get_one();
        self::assertEquals(41,$row->rank);self::assertSame('Delta',$row->title);
        self::assertCount(1,CoverageLifecycleArticle::query()->select([DB::expr('COUNT(*)'),'total'])->get_query()->execute());
        self::assertCount(4,CoverageLifecycleArticle::query()->select(DB::expr('score + 1'))->get_query()->execute());
        $row=CoverageLifecycleArticle::query(['use_view'=>'public'])->from_cache(false)->where('id',1)->get_one();
        self::assertSame('Alpha!',$row->caption);
        self::assertSame('coverage_lifecycle_public',CoverageLifecycleArticle::views()['public']['view']);
    }
    public function testUnknownAndIncompleteViewsAreRejected(): void
    {
        try{CoverageLifecycleArticle::query()->use_view('missing');self::fail('Unknown view must be rejected');}
        catch(OutOfBoundsException $error){self::assertStringContainsString('undefined database view',$error->getMessage());}
        $this->expectException(InvalidArgumentException::class);CoverageLifecycleBadView::views();
    }
    public function testObjectCachingCanBeDisabledAndFlushedForClassOrInstance(): void
    {
        $cached=CoverageLifecycleArticle::find(1);
        self::assertSame($cached,CoverageLifecycleArticle::cached_object(['id'=>1]));
        self::assertFalse(CoverageLifecycleArticle::cached_object(['id'=>null]));
        Orm\Query::caching(false);
        self::assertNotSame($cached,CoverageLifecycleArticle::find(1));
        Orm\Query::caching(true);
        self::assertSame($cached,CoverageLifecycleArticle::find(1));
        CoverageLifecycleArticle::flush_cache($cached);
        self::assertNotSame($cached,CoverageLifecycleArticle::find(1));
        CoverageLifecycleArticle::flush_cache('\\'.CoverageLifecycleArticle::class);
        self::assertFalse(CoverageLifecycleArticle::cached_object(1));
        self::assertSame($this->connection,CoverageLifecycleArticle::connection(true));
        self::assertSame('Alpha',CoverageLifecycleArticle::query()->connection($this->connection)->get_one()->title);
    }
    public function testModelIntrospectionUsesRealSchemaAndRelationshipDefinitions(): void
    {
        self::assertArrayHasKey('title',CoverageLifecycleSchemaArticle::properties());
        self::assertSame('Untitled',CoverageLifecycleArticle::property('title.default'));
        self::assertSame('fallback',CoverageLifecycleArticle::property('missing','fallback'));
        self::assertSame(CoverageLifecycleComment::class,CoverageLifecycleArticle::related_class('comments'));
        self::assertNull(CoverageLifecycleArticle::related_class('missing'));
        self::assertSame([],CoverageLifecycleArticle::condition());
        self::assertSame(['where'=>[['score','>',10]],'order_by'=>['score'=>'DESC']],CoverageLifecycleConditioned::condition());
        self::assertSame([],CoverageLifecycleConditioned::condition('missing'));
        self::assertArrayNotHasKey('secret',CoverageLifecycleArticle::get_filtered_properties());
    }
    public function testModelArrayAccessIterationMappingAndSanitizationPreservePublicData(): void
    {
        $model=CoverageLifecycleArticle::find(1);
        $model['headline']='<mapped>';
        self::assertSame('<mapped>',$model->title);self::assertTrue(isset($model['headline']));
        $model->set_title('method');self::assertSame('method',$model->get_title());
        $model['custom']='value';self::assertTrue(isset($model['custom']));unset($model['custom']);self::assertFalse(isset($model['custom']));
        $model->unset_title();self::assertNull($model->title);
        $model['title']='<b>unsafe</b>';$model->sanitize();self::assertSame('&lt;b&gt;unsafe&lt;/b&gt;',$model->title);$model->unsanitize();
        self::assertSame(['id'=>1],$model->get_pk_assoc());
        $iterated=iterator_to_array($model);self::assertSame('<b>unsafe</b>',$iterated['title']);
        self::assertSame('<b>unsafe</b>',$model->to_object()->title);self::assertArrayNotHasKey('secret',$model->to_array());
        self::assertFalse($model->is_fetched('unknown'));
    }
    public function testCustomObjectsAndLoadedRelationsBecomeScalarExportData(): void
    {
        $model=CoverageLifecycleArticle::find(1);
        $model->stringable=new class{public function __toString():string{return 'text';}};
        $model->object=(object)['name'=>'object'];
        $model->score=(object)['points'=>10];
        $model->get('comments');$model->get('profile');$model->get('category');
        $array=$model->to_array(true);
        self::assertSame('text',$array['stringable']);self::assertSame(['name'=>'object'],$array['object']);self::assertSame(['points'=>10],$array['score']);
        self::assertCount(2,$array['comments']);self::assertSame('About Alpha',$array['profile']['bio']);self::assertSame('News',$array['category']['name']);
        self::assertArrayNotHasKey('comments',$model->to_array(false,false,false,false));
        self::assertTrue($model->is_parent());
    }
    public function testEavContainersRoundTripArraysOverwriteAndDeleteAttributes(): void
    {
        $model=CoverageLifecycleEavArticle::find(1);
        self::assertSame('red',$model->color);self::assertTrue(isset($model->color));
        self::assertSame(['bold'],$model->options);
        $model->color='blue';$model->new_option=['size'=>'large'];self::assertTrue($model->save());
        self::assertSame('blue',$model->color);self::assertSame(['size'=>'large'],$model->new_option);
        $export=$model->to_array(false,false,true);self::assertSame('blue',$export['color']);self::assertArrayNotHasKey('attributes',$export);
        unset($model->color);self::assertFalse(isset($model->color));
        self::assertFalse($model->is_fetched('missing'));
    }
    public function testFromArrayHydratesAndUpdatesSingularAndPluralRelationships(): void
    {
        $model=CoverageLifecycleArticle::forge();
        $model->from_array(['title'=>'Nested','profile'=>['bio'=>'New bio'],'comments'=>[['body'=>'one'],['body'=>'two']]]);
        self::assertTrue($model->profile->is_new());self::assertCount(2,$model->comments);
        self::assertTrue($model->save());self::assertSame('New bio',$model->profile->bio);
        $comment=reset($model->comments);$key=key($model->comments);
        $model->from_array(['profile'=>['bio'=>'Changed'],'comments'=>[$key=>['body'=>'changed']]]);
        self::assertSame('Changed',$model->profile->bio);self::assertSame('changed',$comment->body);
        $model->from_array(['profile'=>$model->profile,'comments'=>[$key=>$comment]]);
        self::assertSame($comment,$model->comments[$key]);
    }
    public function testRegisteredObserversCanBeDisabledAndRemoved(): void
    {
        CoverageLifecycleObserver::$seen=[];
        CoverageLifecycleArticle::register_observer(CoverageLifecycleObserver::class,['events'=>['before_save']]);
        $model=CoverageLifecycleArticle::find(1);$model->title='observed';self::assertTrue($model->save());
        self::assertSame(['observed'],CoverageLifecycleObserver::$seen);
        $model->disable_event('before_save');$model->title='silent';self::assertTrue($model->save());
        self::assertSame(['observed'],CoverageLifecycleObserver::$seen);
        $model->enable_event('before_save');$model->title='again';self::assertTrue($model->save());
        self::assertSame(['observed','again'],CoverageLifecycleObserver::$seen);
        CoverageLifecycleArticle::unregister_observer(CoverageLifecycleObserver::class);
        self::assertNull(CoverageLifecycleArticle::observers(CoverageLifecycleObserver::class));
    }
    public function testEagerRelationsUseNestedJoinsPaginationAndRelationFilters(): void
    {
        $query=CoverageLifecycleArticle::query()->related('comments',['related'=>['article'=>[]],'order_by'=>[['body','DESC'],'id'=>'ASC'],'where'=>[['body','!=','first']]])
            ->related('category')->order_by('comments.body','DESC')->limit(2);
        self::assertSame(['Beta','Alpha'],$this->titles($query->get()));
        self::assertTrue($query->use_subquery());
        self::assertCount(2,$query->get_query()->execute());
        $query=CoverageLifecycleArticle::query()->related(['comments','profile','tags'])->where_open()->where('comments.body','first')->or_where('title','Beta')->where_close()->order_by('comments.body');
        self::assertSame(['Alpha','Beta'],$this->titles($query->get()));
        $query=CoverageLifecycleArticle::query()->related('comments')->group_by('comments.body')->having('comments.body','first');
        self::assertCount(1,$query->get_query()->execute());
    }
    public function testNestedRelationsMustHaveTheirParentLoadedAndExist(): void
    {
        foreach (['missing','comments.missing'] as $relation) {
            try { CoverageLifecycleArticle::query()->related($relation); self::fail('Unknown relation must fail'); }
            catch (UnexpectedValueException $error) { self::assertStringContainsString('was not found',$error->getMessage()); }
        }
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('unloaded relation');
        CoverageLifecycleArticle::query()->related('comments.article')->get();
    }
    public function testAggregatesReturnFalseForAnEmptyGroupedResultAndNoExtrema(): void
    {
        self::assertFalse(CoverageLifecycleArticle::query()->where('id',999)->group_by('category_id')->count());
        self::assertFalse(CoverageLifecycleArticle::query()->where('id',999)->max('score'));
        self::assertFalse(CoverageLifecycleArticle::query()->where('id',999)->min(['score']));
        self::assertEquals(10,CoverageLifecycleArticle::query()->min(['score']));
    }
    public function testQuerySetInsertUpdateAndDeleteAffectPersistedRows(): void
    {
        $id=CoverageLifecycleArticle::query()->set(['title'=>'Inserted','score'=>50])->insert();
        self::assertGreaterThan(4,$id);
        self::assertSame('Inserted',CoverageLifecycleArticle::find($id)->title);
        self::assertTrue(CoverageLifecycleArticle::query()->where('id',$id)->set('title','Updated')->update());
        CoverageLifecycleArticle::flush_cache();self::assertSame('Updated',CoverageLifecycleArticle::find($id)->title);
        self::assertTrue(CoverageLifecycleArticle::query()->where('id',$id)->delete());
        self::assertNull(CoverageLifecycleArticle::find($id));
        $this->db->query(DB::UPDATE,"CREATE TRIGGER ignore_lifecycle_insert BEFORE INSERT ON coverage_lifecycle_articles BEGIN SELECT RAISE(IGNORE); END",false);
        self::assertFalse(CoverageLifecycleArticle::query()->set('title','Ignored')->insert());
    }
    public function testStaticInitializationSupportsViewModelsAndRejectsUnknownPrimaryKeys(): void
    {
        CoverageLifecycleViewModel::_init();
        self::assertSame('Alpha!',CoverageLifecycleViewModel::find(1)->caption);
        self::assertStringContainsString('coverage_lifecycle_inferred',CoverageLifecycleInferred::table());
        $this->expectException(FuelException::class);
        $this->expectExceptionMessage('not defined as properties');
        CoverageLifecycleInvalidPk::_init();
    }
    public function testFrozenAndArrayAccessOperationsDoNotMutatePersistedIdentity(): void
    {
        $model=CoverageLifecycleArticle::find(1);
        $model['id']=999;self::assertSame(1,$model->id);
        self::assertFalse($model['unknown']);
        $model->freeze();
        self::assertFalse($model->save());
        $model['title']='blocked';self::assertSame('Alpha',$model->title);
        try { $model->_relate([]); self::fail('Frozen relations must not be replaced'); }
        catch (Orm\FrozenObject $error) { self::assertStringContainsString('No changes',$error->getMessage()); }
        $model->unfreeze();
        try { $model->_relate('invalid'); self::fail('Invalid relation format must fail'); }
        catch (FuelException $error) { self::assertStringContainsString('should be an array',$error->getMessage()); }
        $model->title='changed';$model->reset();self::assertSame('Alpha',$model->title);
    }
    public function testModelGetterChainsCustomSanitizationAndUnknownMethods(): void
    {
        $model=CoverageLifecycleArticle::find(1);
        self::assertSame('News',$model->get('category->name'));
        self::assertSame('Alpha',$model->get('title->anything'));
        self::assertSame('Alpha',$model->headline);
        $model->custom='<custom>';$model->sanitize();self::assertSame('&lt;custom&gt;',$model->custom);$model->unsanitize();
        $this->expectException(BadMethodCallException::class);$model->unknown_method();
    }
    public function testEavConfigurationMustReferenceAnExistingPluralRelation(): void
    {
        foreach ([CoverageLifecycleMissingEav::class,CoverageLifecycleSingularEav::class] as $class) {
            $model=$class::find(1);
            foreach (['read','write'] as $operation) {
                try { if($operation==='read')$model->missing_attribute;else $model->missing_attribute='value';self::fail('Invalid EAV relation must be rejected'); }
                catch (OutOfBoundsException $error) { self::assertStringContainsString('EAV container',$error->getMessage()); }
            }
        }
    }
    public function testChangeDetectionTracksRelatedReplacementsAndRecursiveEdits(): void
    {
        $model=CoverageLifecycleArticle::find(1);
        $comments=$model->comments;$profile=$model->profile;
        self::assertFalse($model->is_changed('title',true));
        $model->comments[1]->body='edited';
        self::assertTrue($model->is_changed('comments',false,true));
        $model->comments=$comments;$model->comments[1]->body='first';
        unset($model->comments[2]);self::assertTrue($model->is_changed('comments'));
        $model->profile=CoverageLifecycleProfile::forge(['bio'=>'replacement']);self::assertTrue($model->is_changed('profile'));
        $this->expectException(OutOfBoundsException::class);$model->is_changed('unknown');
    }
    public function testHavingComparisonsAssociativeFiltersAndSubqueryOrdering(): void
    {
        self::assertCount(3,CoverageLifecycleArticle::query()->group_by('score')->having('score','>',10)->get_query()->execute());
        self::assertSame(['Alpha','Beta'],$this->titles(CoverageLifecycleArticle::query(['where'=>['category_id'=>1],'order_by'=>['id'=>'ASC']])->get()));
        self::assertSame(['Alpha','Beta'],$this->titles(CoverageLifecycleArticle::query()->related('comments')->order_by('title','ASC')->limit(2)->get()));
    }
    public function testMissingSchemaPropertiesAndDatabaseConfigurationHaveActionableErrors(): void
    {
        try { CoverageLifecycleMissingTable::query()->select();self::fail('A missing table cannot supply model properties'); }
        catch (FuelException $error) { self::assertStringContainsString('No properties found',$error->getMessage()); }
        try { CoverageLifecycleMissingConnection::properties();self::fail('An undefined database connection must fail'); }
        catch (FuelException $error) { self::assertStringContainsString('Listing columns failed',$error->getMessage()); }
        self::assertSame('Model_Coverage_Lifecycle_Comment',CoverageLifecycleShorthand::related_class('coverage_lifecycle_comments'));
    }
    public function testRelationsCannotJoinDifferentConfiguredConnections(): void
    {
        $this->expectException(FuelException::class);
        $this->expectExceptionMessage('different database connections');
        CoverageLifecycleCrossDatabaseArticle::query()->related('comments')->get();
    }
    public function testNativePdoHydrationPreservesPreConstructorProperties(): void
    {
        $model=DB::select()->from('coverage_lifecycle_articles')->where('id',1)->as_object(CoverageLifecycleArticle::class)->execute($this->connection)->current();
        self::assertInstanceOf(CoverageLifecycleArticle::class,$model);
        self::assertFalse($model->is_new());self::assertSame('Alpha',$model->title);self::assertSame(1,$model->id);
    }
    public function testModelConstructorAndSetterRejectUnsupportedInput(): void
    {
        try { new CoverageLifecycleArticle('invalid');self::fail('Scalar data must not be hydrated'); }
        catch (ErrorException $error) { self::assertStringContainsString('array or implement ArrayAccess',$error->getMessage()); }
        $this->expectException(InvalidArgumentException::class);CoverageLifecycleArticle::forge()->set('title');
    }
    public function testObserverNamingFallbackAndFailuresKeepObjectsMutable(): void
    {
        Observer_CoverageLifecycleFallback::$calls=0;
        CoverageLifecycleArticle::register_observer('CoverageLifecycleFallback',['events'=>['after_load']]);
        try { $model=CoverageLifecycleArticle::find(1);self::assertSame(1,Observer_CoverageLifecycleFallback::$calls); }
        finally { CoverageLifecycleArticle::unregister_observer('CoverageLifecycleFallback'); }
        CoverageLifecycleArticle::register_observer(CoverageLifecycleFailingObserver::class,['events'=>['before_save']]);
        try { $model->title='blocked';$model->save();self::fail('Observer failure must propagate'); }
        catch (RuntimeException $error) { self::assertSame('observer refused persistence',$error->getMessage());self::assertFalse($model->frozen()); }
        finally { CoverageLifecycleArticle::unregister_observer(CoverageLifecycleFailingObserver::class); }
        CoverageLifecycleArticle::register_observer('NonexistentLifecycleObserver',['events'=>['after_load']]);
        try { $this->expectException(UnexpectedValueException::class);CoverageLifecycleArticle::find(2); }
        finally { CoverageLifecycleArticle::unregister_observer('NonexistentLifecycleObserver'); }
    }
    public function testFieldsetsCanBeGeneratedAndPopulatedFromModels(): void
    {
        $form=Fieldset::forge('coverage-lifecycle-'.bin2hex(random_bytes(4)));
        CoverageLifecycleArticle::set_form_fields($form,CoverageLifecycleArticle::find(1));
        self::assertNotFalse($form->field('title'));self::assertSame('Alpha',$form->field('title')->get_attribute('value'));
    }
    public function testViewBackedRecordsCannotBeUpdatedAndNullableRelationsExportAsNull(): void
    {
        $model=CoverageLifecycleArticle::query(['use_view'=>'public','from_cache'=>false])->where('id',1)->get_one();
        $model->title='blocked';self::assertFalse($model->save());
        self::assertSame('Alpha',$this->db->query(DB::SELECT,'SELECT title FROM coverage_lifecycle_articles WHERE id=1',false)->get('title'));
        $empty=CoverageLifecycleArticle::find(4);self::assertNull($empty->profile);self::assertNull($empty->to_array()['profile']);
        $model=CoverageLifecycleArticle::find(1);$model->profile; $model->set('profile',['bio'=>'changed in place']);self::assertSame('changed in place',$model->profile->bio);
        $model->title=new class {public function __toString():string{return 'object title';}};
        self::assertSame('object title',$model->to_array()['title']);
    }
    public function testFromArrayRejectsWrongModelTypesForDeclaredRelations(): void
    {
        foreach (['profile'=>CoverageLifecycleTag::forge(['name'=>'wrong']),'comments'=>[new stdClass()]] as $name=>$value) {
            try { CoverageLifecycleArticle::forge()->from_array([$name=>$value]);self::fail('Wrong related model type must be rejected'); }
            catch (FuelException $error) {self::assertStringContainsString('incorrect format',$error->getMessage());}
        }
    }
    public function testEavInvalidSerializedValuesFallBackToStringsAndTypedValuesRemainTyped(): void
    {
        $model=CoverageLifecycleEavArticle::find(1);
        $model->attributes[1]->value=42;self::assertSame(42,$model->color);
        $model->attributes[2]->value='a:invalid}';
        set_error_handler(['Errorhandler','error_handler']);
        try { self::assertSame('a:invalid}',$model->options); }
        finally { restore_error_handler(); }
    }
    public function testMappedPropertyCanBeUnsetThroughItsPublicAlias(): void
    {
        $model=CoverageLifecycleArticle::find(1);
        unset($model->headline);
        self::assertNull($model->title);
        self::assertFalse(isset($model->headline));
    }
    public function testParentDetectionListsRealManyToManyRelationsWithoutOverwritingResults(): void
    {
        self::assertSame(['profile','comments','attributes','tags'],CoverageLifecycleArticle::find(1)->is_parent(true));
        self::assertSame(['comments','tags'],CoverageLifecycleArticle::find(2)->is_parent(true));
        self::assertSame([],CoverageLifecycleArticle::find(4)->is_parent(true));
        self::assertTrue(CoverageLifecycleCompositeParent::find([1,10])->is_parent());
        self::assertSame(['tags'],CoverageLifecycleCompositeParent::find([1,10])->is_parent(true));
        self::assertSame([],CoverageLifecycleCompositeParent::find([1,20])->is_parent(true));
        self::assertEmpty(CoverageLifecycleCompositeParent::find([2,10])->is_parent());
    }
    public function testCustomQueryColumnAndHydrationExtensionsReturnRealModels(): void
    {
        $plain=CoverageLifecyclePlainColumnQuery::forge(CoverageLifecycleArticle::class,$this->connection)->order_by('id','DESC')->get();
        self::assertSame(['Delta','Gamma','Beta','Alpha'],$this->titles($plain));
        CoverageLifecycleArticle::flush_cache();
        $hydrated=CoverageLifecycleHydratedQuery::forge(CoverageLifecycleArticle::class,$this->connection)->where('category_id',1)->get();
        self::assertSame(['Alpha','Beta'],$this->titles($hydrated));
        self::assertFalse($hydrated[1]->is_new());
    }
    public function testHydrationRejectsAChildWhoseParentIsAbsentFromTheRowMetadata(): void
    {
        $query=CoverageLifecycleArticle::query();$result=[];
        $models=['child'=>['model'=>CoverageLifecycleComment::class,'pk'=>['id'],'columns'=>['child_id'=>'id','parent_id'=>'article_id','body'=>'body'],'relation'=>'comments','singular'=>false]];
        $this->expectException(FuelException::class);
        $this->expectExceptionMessage('parent record');
        $query->process_row(['child_id'=>1,'parent_id'=>1,'body'=>'orphan'],$models,$result);
    }
    public function testLegacyObserverDeclarationsStillDispatchRealPersistenceEvents(): void
    {
        CoverageLifecycleObserver::$seen=[];
        foreach([CoverageLifecycleIndexedObservers::class,CoverageLifecycleLegacyObservers::class] as $class){
            $record=$class::find(1);$record->title=$class;self::assertTrue($record->save());
        }
        self::assertSame([CoverageLifecycleIndexedObservers::class,CoverageLifecycleLegacyObservers::class],CoverageLifecycleObserver::$seen);
    }
    public function testChangeDetectionHandlesNewPropertiesMutableKeysAndNewRelatedRecords(): void
    {
        $new=CoverageLifecycleArticle::forge();self::assertTrue($new->is_changed('title'));
        self::assertFalse($new->is_changed('comments'));
        $new->comments=[CoverageLifecycleComment::forge(['body'=>'new'])];self::assertTrue($new->is_changed('comments'));
        $mutable=CoverageLifecycleMutableKey::find(1);$mutable->from_array(['id'=>'1']);self::assertFalse($mutable->is_changed('id'));
        $mutable->from_array(['id'=>99]);self::assertTrue($mutable->is_changed('id'));
        $existing=CoverageLifecycleArticle::find(1);$existing->comments;
        $existing->comments=[CoverageLifecycleComment::find(3)];self::assertTrue($existing->is_changed('comments'));
        self::assertFalse(isset($new->category));$new->category=null;self::assertTrue(isset($new->category));
        unset($new->title);self::assertNull($new->title);
        unset($existing->profile);self::assertNull($existing->profile);
    }
    public function testExplicitPersistenceExtensionsRejectTheWrongLifecycleWithoutWriting(): void
    {
        $saved=CoverageLifecycleExplicitPersistence::find(1);
        self::assertFalse($saved->create_record());
        $new=CoverageLifecycleExplicitPersistence::forge(['title'=>'Not persisted']);
        self::assertFalse($new->update_record());
        self::assertSame(4,CoverageLifecycleArticle::count());
        self::assertSame('Alpha',CoverageLifecycleArticle::find(1)->title);
    }
    public function testFreshSchemaPropertiesCanBePersistedByAnExistingObject(): void
    {
        $model=CoverageLifecycleDynamicSchema::find(1);
        $this->db->query(DB::UPDATE,'ALTER TABLE coverage_lifecycle_articles ADD COLUMN new_score INTEGER',false);
        self::assertNull($model->new_score);
        $model->new_score=75;
        self::assertTrue($model->save());
        self::assertSame(75,$this->db->query(DB::SELECT,'SELECT new_score FROM coverage_lifecycle_articles WHERE id=1',false)->get('new_score'));
    }
    public function testUncomparableFilteredPropertiesAreConservativelyMarkedChanged(): void
    {
        $model=CoverageLifecycleUnavailableFilter::find(1);$model->sanitize();
        self::assertTrue($model->is_changed('title'));
    }
    public function testRelationDeletePolicyVetoRollsBackWithoutDeletingTheParent(): void
    {
        $this->db->query(DB::UPDATE,"UPDATE coverage_lifecycle_comments SET body='protected' WHERE id=1",false);
        $model=CoverageLifecycleGuardedParent::find(1);
        self::assertFalse($model->delete(null,true));
        self::assertFalse($model->frozen());
        self::assertSame(4,CoverageLifecycleArticle::count());self::assertSame(3,CoverageLifecycleComment::count());
    }
    public function testCascadePolicyRetainsChildrenAndDecouplesTheirForeignKeys(): void
    {
        self::assertNotFalse(CoverageLifecyclePreservingParent::find(1)->delete(true));
        self::assertSame(3,CoverageLifecycleArticle::count());self::assertSame(3,CoverageLifecycleComment::count());
        self::assertNull(CoverageLifecycleComment::find(1)->article_id);self::assertNull(CoverageLifecycleComment::find(2)->article_id);
    }
    public function testLockedJunctionRemovalPolicyStopsSaveAndPreservesLinks(): void
    {
        $this->db->query(DB::UPDATE,"UPDATE coverage_lifecycle_tags SET name='locked' WHERE id=1",false);
        $model=CoverageLifecycleGuardedLinks::find(1);$model->tags;unset($model->tags);
        self::assertFalse($model->save(null,true));self::assertFalse($model->frozen());
        self::assertSame(2,(int)$this->db->query(DB::SELECT,'SELECT COUNT(*) AS total FROM coverage_lifecycle_article_tags WHERE article_id=1',false)->get('total'));
    }
    public function testNestedWritePredicatesKeepTheirGroupingAndTargetOnlyMatchingRows(): void
    {
        self::assertTrue(CoverageLifecycleArticle::query()->where_open()->where('id',1)->or_where('id',2)->where_close()->set('score',99)->update());
        self::assertSame([99,99,30,40],array_column($this->db->query(DB::SELECT,'SELECT score FROM coverage_lifecycle_articles ORDER BY id',false)->as_array(),'score'));
        $model=CoverageLifecycleEavArticle::find(1);$model->from_array(['from_array_eav'=>'value']);self::assertTrue($model->save());
        self::assertSame('value',$model->from_array_eav);
    }
    public function testTransportUpdateFailurePreservesDirtyStateAndDoesNotPersistChanges(): void
    {
        $name='lifecycle-transport-'.bin2hex(random_bytes(5));
        $db=CoverageLifecycleFailingTransport::forgeTransport($name,['type'=>'pdo','connection'=>['dsn'=>'sqlite::memory:'],'identifier'=>'"','charset'=>null]);
        Database_Connection::$instances[$name]=$db;
        CoverageLifecycleTransportRecord::set_connection($name);CoverageLifecycleTransportRecord::set_write_connection($name);
        try {
            $db->query(DB::UPDATE,'CREATE TABLE coverage_transport_records (id INTEGER PRIMARY KEY,title TEXT)',false);
            $db->query(DB::INSERT,"INSERT INTO coverage_transport_records VALUES (1,'original')",false);
            CoverageLifecycleObserver::$seen=[];
            $model=CoverageLifecycleTransportRecord::find(1);$model->title='driver-rejected';
            self::assertFalse($model->save());self::assertFalse($model->frozen());self::assertTrue($model->is_changed('title'));
            self::assertSame('original',$db->query(DB::SELECT,'SELECT title FROM coverage_transport_records WHERE id=1',false)->get('title'));
            self::assertSame(['driver-rejected'],CoverageLifecycleObserver::$seen);
            $model->title='accepted';self::assertTrue($model->save());self::assertFalse($model->is_changed('title'));
            self::assertSame('accepted',$db->query(DB::SELECT,'SELECT title FROM coverage_transport_records WHERE id=1',false)->get('title'));
        } finally {
            $db->disconnect();unset(Database_Connection::$instances[$name]);
            CoverageLifecycleTransportRecord::set_connection(null);CoverageLifecycleTransportRecord::set_write_connection(null);
        }
    }
}
