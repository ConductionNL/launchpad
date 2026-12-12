<?php

/**
 * Pass-through shadows of global functions for OCA\LaunchPad\Repair, switched by FunctionShadow.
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

namespace OCA\LaunchPad\Repair;

use OCA\LaunchPad\Tests\Support\FunctionShadow;

if (function_exists('OCA\\LaunchPad\\Repair\\file_exists') === false) {
	/**
	 * Shadow of \file_exists().
	 *
	 * @param mixed ...$args The arguments of the real call.
	 *
	 * @return mixed What the real function or the active override returns.
	 */
	function file_exists(mixed ...$args): mixed {
		return FunctionShadow::call('file_exists', $args);
	}
}

if (function_exists('OCA\\LaunchPad\\Repair\\file_get_contents') === false) {
	/**
	 * Shadow of \file_get_contents().
	 *
	 * @param mixed ...$args The arguments of the real call.
	 *
	 * @return mixed What the real function or the active override returns.
	 */
	function file_get_contents(mixed ...$args): mixed {
		return FunctionShadow::call('file_get_contents', $args);
	}
}

if (function_exists('OCA\\LaunchPad\\Repair\\glob') === false) {
	/**
	 * Shadow of \glob().
	 *
	 * @param mixed ...$args The arguments of the real call.
	 *
	 * @return mixed What the real function or the active override returns.
	 */
	function glob(mixed ...$args): mixed {
		return FunctionShadow::call('glob', $args);
	}
}
