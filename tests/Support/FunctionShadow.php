<?php

/**
 * Namespaced pass-through shadows of global functions, so a test can reach a
 * lib class's branch for a call that cannot fail on a healthy machine (a DNS
 * lookup, tempnam() on a full disk). The shadows in function-shadows/ are
 * loaded by tests/bootstrap.php before any lib class runs, because PHP caches
 * where an unqualified call resolves on its first execution. Every shadow
 * calls the real function unless a test overrides it.
 *

 * @category Test
 * @package  OCA\LaunchPad\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Support;

/**
 * The switch every shadow asks.
 */
final class FunctionShadow {

	/**
	 * The active overrides per function name.
	 *
	 * @var array<string, callable(array, callable): mixed>
	 */
	private static array $overrides = [];

	/**
	 * The calls a shadow passed while an override was active, per function name.
	 *
	 * @var array<string, list<array>>
	 */
	public static array $calls = [];

	/**
	 * Answer calls to this function with the override, which gets the arguments and the real function.
	 *
	 * @param string                           $name     The global function's name.
	 * @param callable(array, callable): mixed $override The override.
	 *
	 * @return void
	 */
	public static function override(string $name, callable $override): void {
		self::$overrides[$name] = $override;
	}//end override()

	/**
	 * Back to the real functions.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$overrides = [];
		self::$calls     = [];
	}//end reset()

	/**
	 * Call the override of this function, or the real one.
	 *
	 * @param string $name The function's name.
	 * @param array  $args The arguments, positional or named.
	 *
	 * @return mixed
	 */
	public static function call(string $name, array $args): mixed {
		if (isset(self::$overrides[$name]) === false) {
			// Spread straight from $args, so a by-reference argument (proc_open's pipes) stays one.
			return ('\\'.$name)(...$args);
		}

		$real = static fn (mixed ...$realArgs): mixed => ('\\'.$name)(...$realArgs);

		self::$calls[$name][] = $args;

		return (self::$overrides[$name])($args, $real);
	}//end call()

	/**
	 * Load every shadow file.
	 *
	 * @return void
	 */
	public static function loadShadows(): void {
		$files = glob(__DIR__.'/function-shadows/*.php');
		if (is_array($files) === false) {
			return;
		}

		foreach ($files as $file) {
			require_once $file;
		}
	}//end loadShadows()
}//end class
