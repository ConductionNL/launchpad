<?php

/**
 * Whether the OpenRegister stubs should stand aside for the real classes.
 *
 * With LaunchPad inside a Nextcloud server and OpenRegister beside it (with or
 * without PHPUNIT_USE_NC_BOOTSTRAP=1) PHPUnit loads the stub files while it
 * collects the tests, before OpenRegister's autoloader exists, so their guards
 * defined the stubs and a later test that loads the real ObjectService died on
 * a fatal: OpenRegister's own ObjectSaveOptions extends
 * OCA\OpenRegister\Contract\ObjectSaveOptions, the stand-alone stub does not.
 * In that mode this registers an autoloader for OpenRegister's lib and returns
 * true, and the stub files return without defining anything. Outside a server,
 * or without OpenRegister, it returns false and the stubs apply.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

$launchpadOpenRegisterLib = dirname(__DIR__, 3) . '/openregister/lib';
if (is_file(dirname(__DIR__, 4) . '/lib/base.php') === false || is_dir($launchpadOpenRegisterLib) === false) {
	return false;
}

if (defined('LAUNCHPAD_TESTS_OPENREGISTER_AUTOLOAD') === false) {
	define('LAUNCHPAD_TESTS_OPENREGISTER_AUTOLOAD', true);
	spl_autoload_register(
		static function (string $class) use ($launchpadOpenRegisterLib): void {
			$prefix = 'OCA\\OpenRegister\\';
			if (str_starts_with($class, $prefix) === false) {
				return;
			}

			$file = $launchpadOpenRegisterLib . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
			if (is_file($file) === true) {
				require_once $file;
			}
		}
	);
}

return true;
