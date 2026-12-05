<?php

use Orm\InvalidContentType;
use Orm\Observer_Typing;
use PHPUnit\Framework\TestCase;

final class ObserverTypingTest extends TestCase
{
	protected function setUp(): void
	{
		ObserverTypingWakeupProbe::$wakeups = 0;
	}

	public function testUnicodeTruncationKeepsACompleteCharacterAtTheColumnBoundary(): void
	{
		$prefix = str_repeat('a', 249)."\u{00a0}";
		$result = Observer_Typing::type_string($prefix.'tail', array('character_maximum_length' => 250));

		self::assertSame($prefix, $result);
		self::assertSame(1, preg_match('//u', $result));
	}

	public function testUnicodeCharactersAreNotTruncatedWhenTheyFitTheColumn(): void
	{
		self::assertSame('é🙂日', Observer_Typing::type_string('é🙂日', array('character_maximum_length' => 3)));
		self::assertSame('é🙂', Observer_Typing::type_string('é🙂日', array('character_maximum_length' => 2)));
	}

	public function testTruncationUsesTheFrameworkEncoding(): void
	{
		$encoding = mb_internal_encoding();
		mb_internal_encoding('ISO-8859-1');
		try
		{
			self::assertSame('é', Observer_Typing::type_string('éé', array('character_maximum_length' => 1)));
		}
		finally
		{
			mb_internal_encoding($encoding);
		}
	}

	public function testAsciiAndUnlimitedStringsKeepTheirExistingBehavior(): void
	{
		self::assertSame('ab', Observer_Typing::type_string('abcd', array('character_maximum_length' => 2)));
		foreach (array(array(), array('character_maximum_length' => 0), array('character_maximum_length' => -1)) as $settings)
		{
			self::assertSame('é🙂abcd', Observer_Typing::type_string('é🙂abcd', $settings));
		}
	}

	public function testSerializedArraysAndScalarsRoundTrip(): void
	{
		foreach (array(array('nested' => array('é', false, null, 0)), false, null, 0, 1.25, '', 'é🙂') as $value)
		{
			self::assertSame($value, Observer_Typing::type_unserialize(Observer_Typing::type_serialize($value, array())));
		}
		self::assertSame(array(), Observer_Typing::type_unserialize(''));
	}

	public function testSerializedObjectsCannotRunMagicMethodsByDefault(): void
	{
		$value = array('object' => new ObserverTypingWakeupProbe());
		$result = Observer_Typing::type_unserialize(serialize($value));

		self::assertSame(0, ObserverTypingWakeupProbe::$wakeups);
		self::assertInstanceOf(__PHP_Incomplete_Class::class, $result['object']);
	}

	public function testExplicitClassAllowlistRestoresTrustedObjects(): void
	{
		$result = Observer_Typing::type_unserialize(serialize(new ObserverTypingWakeupProbe()), array(
			'unserialize_allowed_classes' => array(ObserverTypingWakeupProbe::class),
		));

		self::assertInstanceOf(ObserverTypingWakeupProbe::class, $result);
		self::assertSame(1, ObserverTypingWakeupProbe::$wakeups);
	}

	public function testAllowlistDoesNotAllowOtherClasses(): void
	{
		$result = Observer_Typing::type_unserialize(serialize(new ObserverTypingWakeupProbe()), array(
			'unserialize_allowed_classes' => array(stdClass::class),
		));

		self::assertSame(0, ObserverTypingWakeupProbe::$wakeups);
		self::assertInstanceOf(__PHP_Incomplete_Class::class, $result);
	}

	public function testUnrestrictedObjectDeserializationCannotBeEnabled(): void
	{
		$this->expectException(InvalidContentType::class);
		Observer_Typing::type_unserialize(serialize(new ObserverTypingWakeupProbe()), array('unserialize_allowed_classes' => true));
	}

	public function testInvalidAllowlistEntriesAreRejected(): void
	{
		$this->expectException(InvalidContentType::class);
		Observer_Typing::type_unserialize('a:0:{}', array('unserialize_allowed_classes' => array(123)));
	}

	public function testLengthRepairAlsoPreventsObjectInstantiation(): void
	{
		$serialized = serialize(array('text' => 'é', 'object' => new ObserverTypingWakeupProbe()));
		$serialized = str_replace('s:2:"é";', 's:1:"é";', $serialized);
		set_error_handler(static function ($severity, $message, $file, $line) {
			throw new PhpErrorException($message, 0, $severity, $file, $line);
		});
		try
		{
			$result = Observer_Typing::type_unserialize($serialized);
		}
		finally
		{
			restore_error_handler();
		}

		self::assertSame('é', $result['text']);
		self::assertSame(0, ObserverTypingWakeupProbe::$wakeups);
		self::assertInstanceOf(__PHP_Incomplete_Class::class, $result['object']);
	}

	public function testEncryptedValuesRoundTripWithDefaultAndColumnSpecificKeys(): void
	{
		Config::load(array('sodium' => array('cipherkey' => str_repeat('11', 32))), 'crypt');
		foreach (array(array(), array('encryption_key' => str_repeat('22', 32))) as $settings)
		{
			$settings['data_type'] = 'encrypt';
			foreach (array(array('message' => 'é🙂', 'enabled' => false), 'private text', false, 0) as $value)
			{
				$ciphertext = Observer_Typing::typecast('secret', $value, $settings, 'before');
				self::assertNotSame($value, $ciphertext);
				self::assertSame($value, Observer_Typing::typecast('secret', $ciphertext, $settings, 'after'));
			}
		}
	}

	public function testEncryptedObjectUsesTheSameSafeDeserializationPolicy(): void
	{
		Config::load(array('sodium' => array('cipherkey' => str_repeat('11', 32))), 'crypt');
		$settings = array('encryption_key' => str_repeat('22', 32));
		$ciphertext = Observer_Typing::type_encrypt(new ObserverTypingWakeupProbe(), $settings);
		$result = Observer_Typing::type_decrypt($ciphertext, $settings);

		self::assertSame(0, ObserverTypingWakeupProbe::$wakeups);
		self::assertInstanceOf(__PHP_Incomplete_Class::class, $result);
		$settings['unserialize_allowed_classes'] = array(ObserverTypingWakeupProbe::class);
		self::assertInstanceOf(ObserverTypingWakeupProbe::class, Observer_Typing::type_decrypt($ciphertext, $settings));
		self::assertSame(1, ObserverTypingWakeupProbe::$wakeups);
	}

	public function testWrongEncryptionKeyFailsWithoutReturningData(): void
	{
		Config::load(array('sodium' => array('cipherkey' => str_repeat('11', 32))), 'crypt');
		$ciphertext = Observer_Typing::type_encrypt('private text', array('encryption_key' => str_repeat('22', 32)));
		$this->expectException(InvalidContentType::class);
		$this->expectExceptionMessage('Value could not be decrypted.');
		Observer_Typing::type_decrypt($ciphertext, array('encryption_key' => str_repeat('33', 32)));
	}
}

final class ObserverTypingWakeupProbe
{
	public static $wakeups = 0;

	public function __wakeup(): void
	{
		self::$wakeups++;
	}
}
