<?php

/**
 * PHPUnit bootstrap.
 *
 * Loads Composer's autoloader (the module and test classes are PSR-4 mapped in
 * the root composer.json) and the Magento doubles in tests/stubs.
 */

// phpcs:ignoreFile

define('MOBIPAID_MODULE_DIR', dirname(__DIR__) . '/src/app/code/Mobipaid/Mobipaid');

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once __DIR__ . '/stubs/magento.php';
