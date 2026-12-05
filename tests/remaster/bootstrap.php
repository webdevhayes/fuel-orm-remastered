<?php
/** Standalone ORM regressions against the real remastered core. @license MIT */

$ormPath = getenv('FUEL_ORM_PATH') ?: dirname(__DIR__, 2);
$corePath = getenv('FUEL_CORE_PATH');
if ( ! $corePath)
{
	foreach (array(dirname($ormPath).'/fuel-core-remastered', dirname($ormPath, 2).'/core') as $candidate)
	{
		if (is_file($candidate.'/bootstrap_autoload.php'))
		{
			$corePath = $candidate;
			break;
		}
	}
}
if ( ! $corePath or ! is_file($corePath.'/bootstrap_autoload.php'))
{
	throw new RuntimeException('Set FUEL_CORE_PATH to a checkout of fuel-core-remastered with Composer dependencies installed.');
}

define('DS', DIRECTORY_SEPARATOR);
define('CRLF', "\r\n");
define('COREPATH', realpath($corePath).DS);
define('ORMPATH', realpath($ormPath).DS);
define('APPPATH', __DIR__.DS.'fixtures'.DS.'app'.DS);
define('PKGPATH', dirname(ORMPATH).DS);
define('DOCROOT', __DIR__.DS.'fixtures'.DS.'public'.DS);
define('VENDORPATH', COREPATH.'vendor'.DS);
define('MBSTRING', extension_loaded('mbstring'));
define('FUEL_START_TIME', microtime(true));
define('FUEL_START_MEM', memory_get_usage());
define('FUEL_ORM_TEST_TMP', sys_get_temp_dir().DS.'fuel-orm-remaster-'.getmypid().'-'.bin2hex(random_bytes(6)).DS);

require VENDORPATH.'autoload.php';
require COREPATH.'classes/autoloader.php';
class_alias('Fuel\\Core\\Autoloader', 'Autoloader');
require COREPATH.'base.php';
require COREPATH.'bootstrap_autoload.php';
setup_autoloader();
Autoloader::register();
require ORMPATH.'bootstrap.php';

Fuel::$is_test = true;
Fuel::$is_cli = true;
Fuel::$env = Fuel::TEST;
Fuel::$encoding = 'UTF-8';
date_default_timezone_set('UTC');
MBSTRING and mb_internal_encoding('UTF-8');

foreach (array('cache', 'logs', 'tmp') as $directory)
{
	if ( ! mkdir(FUEL_ORM_TEST_TMP.$directory, 0700, true) and ! is_dir(FUEL_ORM_TEST_TMP.$directory))
	{
		throw new RuntimeException('Could not create the isolated ORM test directory.');
	}
}
register_shutdown_function(static function () {
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(FUEL_ORM_TEST_TMP, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
	foreach ($files as $file)
	{
		$file->isDir() && ! $file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
	}
	rmdir(FUEL_ORM_TEST_TMP);
});

Config::load(require COREPATH.'config/config.php');
Config::set('cache_dir', FUEL_ORM_TEST_TMP.'cache'.DS);
Config::set('log_path', FUEL_ORM_TEST_TMP.'logs'.DS);
Config::set('temp_dir', FUEL_ORM_TEST_TMP.'tmp'.DS);
Config::set('profiling', false);
Config::load(require ORMPATH.'config/orm.php', 'orm');
Config::load(require COREPATH.'config/db.php', 'db');
Finder::instance()->add_path(ORMPATH);

// Base model classes have no table metadata. Application model autoloading
// normally initializes the concrete subclass, so preload these bases directly.
require ORMPATH.'classes/model.php';
require ORMPATH.'classes/model/soft.php';
require ORMPATH.'classes/model/temporal.php';
require ORMPATH.'classes/model/nestedset.php';
