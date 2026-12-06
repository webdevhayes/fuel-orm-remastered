<?php
require_once __DIR__.'/ModelQueryLifecycleCoverageTest.php';

class CoverageValidationChild extends Orm\Model
{
    protected static $_table_name='coverage_lifecycle_comments';
    protected static $_properties=[
        'id','article_id'=>['skip'=>true],
        'body'=>['label'=>'Body','form'=>['type'=>'select','options'=>['first'=>'First',['nested'=>'Nested']]],'validation'=>['trim','min_length'=>[2]]],
    ];
    protected static $_observers=['Orm\\Observer_Validation'=>['events'=>['before_insert','before_update']]];
}
class CoverageValidationParent extends CoverageLifecycleArticle
{
    protected static $_has_many=['comments'=>['model_to'=>CoverageValidationChild::class,'key_from'=>'id','key_to'=>'article_id']];
}

final class ObserverBoundaryCoverageTest extends ModelQueryLifecycleTestCase
{
    public function testValidationBuildsTabularRowsForExistingAndNewModels(): void
    {
        $parent=CoverageValidationParent::find(1);
        $form=Fieldset::forge('coverage_validation_'.bin2hex(random_bytes(4)));
        $form->set_tabular_form(CoverageValidationChild::class,'comments',$parent,2);
        self::assertNotFalse($form->field('comments[1][body]',true));
        self::assertNotFalse($form->field('comments_new[0][body]',true));
        self::assertNotFalse($form->field('comments_new[1][body]',true));
        self::assertSame('', $form->field('comments[1][body]',true)->label);
        $fields=Orm\Observer_Validation::set_fields(CoverageValidationChild::class);
        self::assertSame($fields,Orm\Observer_Validation::set_fields(CoverageValidationChild::class));
        self::assertSame('First',$fields->field('body')->options['first']);
    }
    public function testValidationObserverInsertUpdateAndFailureExposeTheActualFieldset(): void
    {
        $model=CoverageValidationChild::forge(['article_id'=>1,'body'=>' trim me ']);
        $observer=new Orm\Observer_Validation();
        $observer->before_save($model);self::assertSame('trim me',$model->body);
        self::assertTrue($model->save());$model->body=' updated ';self::assertTrue($model->save());self::assertSame('updated',$model->body);
        $model->body='x';
        try{$observer->before_update($model);self::fail('Short text must fail model validation');}
        catch(Orm\ValidationFailed $error){self::assertInstanceOf(Fieldset::class,$error->get_fieldset());self::assertNotFalse($error->get_fieldset()->field('body'));}
    }
    public function testValidationExceptionRejectsIncorrectPreviousAndFieldsetTypes(): void
    {
        foreach([['previous'=>1],['fieldset'=>1]] as $input){
            try{new Orm\ValidationFailed('invalid',0,$input['previous']??null,$input['fieldset']??null);self::fail('Invalid exception metadata must be rejected');}
            catch(FuelException $error){self::assertStringContainsString('must be an instance',$error->getMessage());}
        }
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidDates')]
    public function testMalformedDatabaseDatesHaveUsefulTypeErrors(string $type): void
    {
        $this->expectException(Orm\InvalidContentType::class);
        $this->expectExceptionMessage('can not be converted to a Date object');
        Orm\Observer_Typing::type_time_decode('invalid',['data_type'=>$type]);
    }
    public static function invalidDates(): array {return [['datetime'],['date'],['time'],['time_mysql']];}
    public function testDecodedDatesKeepTheRequestedDisplayPattern(): void
    {
        $date=Orm\Observer_Typing::type_time_decode('2020-05-06',['data_type'=>'date','form'=>['format'=>'%d/%m/%Y']]);
        self::assertSame('06/05/2020',(string)$date);
    }
    public function testDateEncodingRejectsOtherObjectsAtItsDeclaredTypeBoundary(): void
    {
        $this->expectException(TypeError::class);
        Orm\Observer_Typing::type_time_encode(new stdClass(),['data_type'=>'date']);
    }
    public function testEncryptionChecksTheActualCiphertextColumnLength(): void
    {
        Config::load(['sodium'=>['cipherkey'=>str_repeat('11',32)]],'crypt');
        $settings=['encryption_key'=>str_repeat('22',32),'character_maximum_length'=>1024];
        $cipher=Orm\Observer_Typing::type_encrypt('secret',$settings);self::assertSame('secret',Orm\Observer_Typing::type_decrypt($cipher,$settings));
        $this->expectException(Orm\InvalidContentType::class);$this->expectExceptionMessage('exceeds max string length');
        Orm\Observer_Typing::type_encrypt('secret',array_replace($settings,['character_maximum_length'=>40]));
    }
    public function testUnserializeRethrowsNonOffsetWarnings(): void
    {
        set_error_handler(static function($level,$message,$file,$line){throw new PhpErrorException($message,0,$level,$file,$line);});
        try{
            $this->expectException(PhpErrorException::class);
            // A second copy of an array index is valid serialization with trailing bytes,
            // which PHP 8.4 reports separately from offset corruption.
            Orm\Observer_Typing::type_unserialize('a:0:{}trailing');
        }finally{restore_error_handler();}
    }
}
