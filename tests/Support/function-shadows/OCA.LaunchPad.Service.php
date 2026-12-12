<?php

/**
 * Pass-through shadows of global functions for OCA\LaunchPad\Service, switched by FunctionShadow.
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

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Tests\Support\FunctionShadow;

if (function_exists('OCA\\LaunchPad\\Service\\dns_get_record') === false) {
	/**
	 * Shadow of \dns_get_record().
	 *
	 * @param mixed ...$args The arguments of the real call.
	 *
	 * @return mixed What the real function or the active override returns.
	 */
	function dns_get_record(mixed ...$args): mixed {
		return FunctionShadow::call('dns_get_record', $args);
	}
}

if (function_exists('OCA\\LaunchPad\\Service\\tempnam') === false) {
	/**
	 * Shadow of \tempnam().
	 *
	 * @param mixed ...$args The arguments of the real call.
	 *
	 * @return mixed What the real function or the active override returns.
	 */
	function tempnam(mixed ...$args): mixed {
		return FunctionShadow::call('tempnam', $args);
	}
}
