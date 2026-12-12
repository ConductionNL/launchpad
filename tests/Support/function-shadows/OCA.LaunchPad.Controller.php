<?php

/**
 * Pass-through shadows of global functions for OCA\LaunchPad\Controller, switched by FunctionShadow.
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

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Tests\Support\FunctionShadow;

if (function_exists('OCA\\LaunchPad\\Controller\\file_exists') === false) {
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

if (function_exists('OCA\\LaunchPad\\Controller\\file_get_contents') === false) {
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

if (function_exists('OCA\\LaunchPad\\Controller\\is_uploaded_file') === false) {
	/**
	 * Shadow of \is_uploaded_file().
	 *
	 * @param mixed ...$args The arguments of the real call.
	 *
	 * @return mixed What the real function or the active override returns.
	 */
	function is_uploaded_file(mixed ...$args): mixed {
		return FunctionShadow::call('is_uploaded_file', $args);
	}
}

if (function_exists('OCA\\LaunchPad\\Controller\\fopen') === false) {
	/**
	 * Shadow of \fopen().
	 *
	 * @param mixed ...$args The arguments of the real call.
	 *
	 * @return mixed What the real function or the active override returns.
	 */
	function fopen(mixed ...$args): mixed {
		return FunctionShadow::call('fopen', $args);
	}
}
