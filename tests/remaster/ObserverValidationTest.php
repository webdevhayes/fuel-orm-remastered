<?php

use Orm\Observer_Validation;
use Orm\ValidationFailed;
use PHPUnit\Framework\TestCase;

final class ObserverValidationTest extends TestCase
{
	public function testInsertAndUpdateBothIgnoreFormOnlyFields(): void
	{
		$calls = 0;
		$fieldset = Observer_Validation::set_fields(ObserverValidationFormRecord::class);
		$fieldset->add('upload')->add_rule(static function ($value) use (&$calls) {
			$calls++;
			return false;
		});

		foreach (array(true, false) as $isNew)
		{
			$model = new ObserverValidationFormRecord(array('id' => 1, 'name' => 'before', 'note' => 'before', 'ignored' => 'keep'), $isNew, null, false);
			$model->name = ' after ';
			(new Observer_Validation())->validate($model);
			self::assertSame('after', $model->name);
			self::assertFalse(isset($model->upload));
		}
		self::assertSame(0, $calls);
	}

	public function testPropertiesSkippedFromValidationAreNotOverwritten(): void
	{
		$model = new ObserverValidationRecord(array('name' => ' valid ', 'note' => 'note', 'ignored' => 'keep'));
		(new Observer_Validation())->validate($model);

		self::assertSame('valid', $model->name);
		self::assertSame('keep', $model->ignored);
	}

	public function testChangedNullValuesStillRunRequiredValidation(): void
	{
		$model = new ObserverValidationRecord(array('id' => 1, 'name' => 'valid', 'note' => 'note'), false, null, false);
		$model->name = null;

		$this->expectException(ValidationFailed::class);
		(new Observer_Validation())->validate($model);
	}

	public function testNewModelsStillValidateAllModelProperties(): void
	{
		$model = new ObserverValidationRecord(array('note' => 'note'));
		$this->expectException(ValidationFailed::class);
		(new Observer_Validation())->validate($model);
	}

	public function testUpdatesOnlyValidateChangedProperties(): void
	{
		$calls = 0;
		$fieldset = Observer_Validation::set_fields(ObserverValidationUnchangedRecord::class);
		$fieldset->field('name')->add_rule(static function ($value) use (&$calls) {
			$calls++;
			return true;
		});
		$model = new ObserverValidationUnchangedRecord(array('id' => 1, 'name' => ' untouched ', 'note' => 'before', 'ignored' => 'keep'), false, null, false);
		$model->note = ' after ';
		(new Observer_Validation())->validate($model);

		self::assertSame(0, $calls);
		self::assertSame(' untouched ', $model->name);
		self::assertSame('after', $model->note);
		self::assertSame('keep', $model->ignored);
	}
}

class ObserverValidationRecord extends Orm\Model
{
	protected static $_properties = array(
		'id',
		'name' => array('validation' => array('trim', 'required')),
		'note' => array('validation' => array('trim')),
		'ignored' => array('skip' => true),
	);
	protected static $_observers = array();
}

class ObserverValidationFormRecord extends ObserverValidationRecord {}
class ObserverValidationUnchangedRecord extends ObserverValidationRecord {}
