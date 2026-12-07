<?php
require_once __DIR__.'/ModelQueryLifecycleCoverageTest.php';

class CoverageSlugRecord extends Orm\Model
{
    protected static $_table_name='coverage_slug_records';
    protected static $_properties=['id','title','subtitle','slug'];
    protected static $_observers=['Orm\\Observer_Slug'=>['events'=>['before_insert','before_update']]];
}
class CoverageSlugManualRecord extends CoverageSlugRecord
{
    protected static $_observers=['Orm\\Observer_Slug'=>['events'=>['before_insert','before_update'],'source'=>['title','subtitle'],'property'=>'slug','separator'=>'-','overwrite'=>false,'unique'=>true]];
}
class CoverageSlugNonuniqueRecord extends CoverageSlugRecord
{
    protected static $_observers=['Orm\\Observer_Slug'=>['events'=>['before_insert','before_update'],'overwrite'=>false,'unique'=>false]];
}
class CoverageSlugSoftRecord extends Orm\Model_Soft
{
    protected static $_table_name='coverage_slug_soft';
    protected static $_properties=['id','title','subtitle','slug','deleted_at'];
    protected static $_soft_delete=['deleted_field'=>'deleted_at'];
    protected static $_observers=['Orm\\Observer_Slug'=>['events'=>['before_insert','before_update']]];
}
class CoverageSlugTemporalRecord extends Orm\Model_Temporal
{
    protected static $_table_name='coverage_slug_temporal';
    protected static $_properties=['id','title','subtitle','slug','temporal_start','temporal_end'];
    protected static $_temporal=[];
}
class CoverageAuditRecord extends Orm\Model
{
    protected static $_table_name='coverage_audit_records';
    protected static $_properties=['id','title'];
    protected static $_observers=['Orm\\Observer_Audit'=>['events'=>['before_insert','after_insert','before_update','after_update','before_delete','after_delete']]];
}
class CoverageAuditCustomKeyRecord extends CoverageAuditRecord {}

#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class ObserverPersistenceCoverageTest extends ModelQueryLifecycleTestCase
{
    private ?\Session_File $session=null;
    protected function setUp(): void
    {
        parent::setUp();
        foreach([
            'CREATE TABLE coverage_slug_records (id INTEGER PRIMARY KEY AUTOINCREMENT,title TEXT,subtitle TEXT,slug TEXT)',
            'CREATE TABLE coverage_slug_soft (id INTEGER PRIMARY KEY AUTOINCREMENT,title TEXT,subtitle TEXT,slug TEXT,deleted_at INTEGER)',
            'CREATE TABLE coverage_slug_temporal (id INTEGER,title TEXT,subtitle TEXT,slug TEXT,temporal_start INTEGER,temporal_end INTEGER,PRIMARY KEY(id,temporal_start,temporal_end))',
            'CREATE TABLE coverage_audit_records (id INTEGER PRIMARY KEY AUTOINCREMENT,title TEXT)',
            'CREATE TABLE coverage_audit_headers (id INTEGER PRIMARY KEY AUTOINCREMENT,"key" TEXT,user_id INTEGER,ip TEXT,first INTEGER,last INTEGER)',
            'CREATE TABLE coverage_audit_headers_diff (id INTEGER PRIMARY KEY AUTOINCREMENT,audit_id INTEGER,logged INTEGER,type TEXT,model TEXT,diff TEXT)',
        ] as $sql)$this->db->query(DB::UPDATE,$sql,false);
    }
    protected function tearDown(): void
    {
        if($this->session && $this->session->get_state()==='started')$this->session->close(false);
        parent::tearDown();
    }
    public function testSlugCollisionsChooseTheNextNumericSuffixAndIgnoreLongerWords(): void
    {
        $this->db->query(DB::INSERT,"INSERT INTO coverage_slug_records VALUES (1,'Same',NULL,'same'),(2,'Same',NULL,'same-2'),(3,'Same extra',NULL,'same-extra')",false);
        $model=CoverageSlugRecord::forge(['title'=>'Same']);self::assertTrue($model->save());self::assertSame('same-3',$model->slug);
        $next=CoverageSlugRecord::forge(['title'=>'Same']);self::assertTrue($next->save());self::assertSame('same-4',$next->slug);
        $model->title='Changed title';self::assertTrue($model->save());self::assertSame('changed-title',$model->slug);
        $model->subtitle='source unchanged';self::assertTrue($model->save());self::assertSame('changed-title',$model->slug);
    }
    public function testManualSlugsCanBePreservedAndRecomputedAfterSourceChanges(): void
    {
        $model=CoverageSlugManualRecord::forge(['title'=>'Title','subtitle'=>'Subtitle','slug'=>'manual']);self::assertTrue($model->save());self::assertSame('manual',$model->slug);
        $model->title='Another';self::assertTrue($model->save());self::assertSame('another-subtitle',$model->slug);
        $model->title='Changed';$model->slug='chosen';self::assertTrue($model->save());self::assertSame('chosen',$model->slug);
        $duplicate=CoverageSlugManualRecord::forge(['title'=>'Different','subtitle'=>'Source','slug'=>'chosen']);
        $this->expectException(FuelException::class);$this->expectExceptionMessage('already exists');$duplicate->save();
    }
    public function testUniquenessCanBeDisabledForExplicitSlugs(): void
    {
        foreach([1,2] as $unused){$model=CoverageSlugNonuniqueRecord::forge(['title'=>'Title','slug'=>'same']);self::assertTrue($model->save());}
        self::assertSame(2,CoverageSlugNonuniqueRecord::query()->where('slug','same')->count());
    }
    public function testSoftDeletedSlugsStillReserveTheirNamesAndFilteringIsRestored(): void
    {
        $this->db->query(DB::INSERT,"INSERT INTO coverage_slug_soft VALUES (1,'Reserved',NULL,'reserved',123)",false);
        CoverageSlugSoftRecord::enable_filter();
        $model=CoverageSlugSoftRecord::forge(['title'=>'Reserved']);self::assertTrue($model->save());
        self::assertSame('reserved-1',$model->slug);self::assertTrue(CoverageSlugSoftRecord::get_filter_status());
        self::assertSame(1,CoverageSlugSoftRecord::count());
    }
    public function testTemporalSlugChecksOnlyCurrentRevisionsOfOtherObjects(): void
    {
        $max=CoverageSlugTemporalRecord::temporal_property('max_timestamp');
        $this->db->query(DB::INSERT,"INSERT INTO coverage_slug_temporal VALUES (1,'Temporal',NULL,'temporal',100,$max),(2,'Temporal',NULL,'temporal-8',50,100)",false);
        $observer=new Orm\Observer_Slug(CoverageSlugTemporalRecord::class);
        $model=CoverageSlugTemporalRecord::forge(['title'=>'Temporal']);
        $observer->before_insert($model);self::assertSame('temporal-1',$model->slug);
    }
    private function authenticatedSession(): void
    {
        $auth=getenv('FUEL_AUTH_PATH') ?: dirname(rtrim(ORMPATH,DS)).'/fuel-auth-remastered';
        self::assertFileExists($auth.'/bootstrap.php','Install the real sibling Auth checkout or set FUEL_AUTH_PATH for audit observer integration.');
        require_once $auth.'/bootstrap.php';require_once $auth.'/classes/auth.php';
        Finder::instance()->add_path($auth.'/');Config::load('auth',true);Config::load('simpleauth',true);
        class_exists('Session');$_COOKIE=[];$_SERVER['REMOTE_ADDR']='127.0.0.1';$_SERVER['HTTP_USER_AGENT']='ORM audit coverage';
        $settings=require COREPATH.'config/session.php';$settings['driver']='file';
        $settings['file']=['cookie_name'=>'coverage-audit-'.bin2hex(random_bytes(4)),'path'=>FUEL_ORM_TEST_TMP.'tmp','gc_probability'=>0];
        $settings['match_ua']=false;$settings['rotation_time']=false;$settings['encrypt_cookie']=false;Config::set('session',$settings);
        $this->session=Session::forge();
        $this->db->query(DB::UPDATE,'CREATE TABLE coverage_audit_users (id INTEGER PRIMARY KEY,username TEXT,password TEXT,salt TEXT,email TEXT,"group" INTEGER,profile_fields TEXT,last_login INTEGER,login_hash TEXT,created_at INTEGER,updated_at INTEGER)',false);
        $this->db->query(DB::INSERT,"INSERT INTO coverage_audit_users VALUES (1,'auditor','','','auditor@example.test',1,'a:0:{}',0,'',0,0)",false);
        Config::set('auth',['driver'=>['Simpleauth'=>['id'=>'auditor','drivers'=>[]]],'salt'=>'audit-test','iterations'=>100]);
        Config::set('simpleauth',['table_name'=>'coverage_audit_users','table_columns'=>['*'],'db_connection'=>$this->connection,'guest_login'=>false,'remember_me'=>['enabled'=>false]]);
        \Auth\Auth::_init();self::assertTrue(\Auth::instance('auditor')->force_login(1));
    }
    public function testAuditObserverRecordsInsertUpdateDeleteDiffsInOneSessionHeader(): void
    {
        $this->authenticatedSession();Config::set('orm.audit',['enabled'=>true,'table'=>'coverage_audit_headers','session_key'=>null]);
        $model=CoverageAuditRecord::forge(['title'=>'first']);self::assertTrue($model->save());
        $model->title='second';self::assertTrue($model->save());self::assertNotFalse($model->delete());
        $headers=DB::select()->from('coverage_audit_headers')->execute()->as_array();self::assertCount(1,$headers);self::assertEquals(1,$headers[0]['user_id']);
        $diffs=DB::select()->from('coverage_audit_headers_diff')->order_by('id')->execute()->as_array();
        self::assertSame(['INSERT','UPDATE','DELETE'],array_column($diffs,'type'));
        $changed=json_decode($diffs[1]['diff'],true);self::assertSame('first',$changed[0]['title']);self::assertSame('second',$changed[1]['title']);
        self::assertSame(CoverageAuditRecord::class,$diffs[0]['model']);
    }
    public function testAuditObserverCanUseACustomSessionIdentity(): void
    {
        $this->authenticatedSession();Session::set('audit-identity','known-session');
        Config::set('orm.audit',['enabled'=>true,'table'=>'coverage_audit_headers','session_key'=>'audit-identity']);
        self::assertTrue(CoverageAuditCustomKeyRecord::forge(['title'=>'record'])->save());
        self::assertSame('known-session',DB::select('key')->from('coverage_audit_headers')->execute()->get('key'));
    }
    public function testDisabledAuditObserverDoesNotCreateAuditRows(): void
    {
        Config::set('orm.audit',['enabled'=>false,'table'=>'coverage_audit_headers']);
        $model=CoverageAuditRecord::forge(['title'=>'first']);self::assertTrue($model->save());$model->title='second';self::assertTrue($model->save());self::assertNotFalse($model->delete());
        self::assertSame(0,(int)DB::select(DB::expr('COUNT(*) AS total'))->from('coverage_audit_headers_diff')->execute()->get('total'));
    }
}
