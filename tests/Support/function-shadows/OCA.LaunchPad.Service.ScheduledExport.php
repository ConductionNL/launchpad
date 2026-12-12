<?php

/**
 * Pass-through shadows of global functions for OCA\LaunchPad\Service\ScheduledExport, switched by FunctionShadow.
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

namespace OCA\LaunchPad\Service\ScheduledExport;

use OCA\LaunchPad\Tests\Support\FunctionShadow;

if (function_exists('OCA\\LaunchPad\\Service\\ScheduledExport\\tempnam') === false) {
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

if (function_exists('OCA\\LaunchPad\\Service\\ScheduledExport\\proc_open') === false) {
	/**
	 * Shadow of \proc_open(), with its by-reference pipes kept.
	 *
	 * @param array|string $command        The command.
	 * @param array        $descriptorSpec The descriptors.
	 * @param mixed        $pipes          Receives the pipes.
	 * @param string|null  $cwd            The working directory.
	 * @param array|null   $envVars        The environment.
	 * @param array|null   $options        The options.
	 *
	 * @return mixed The process, false, or what the active override returns.
	 */
	function proc_open(
		array|string $command,
		array $descriptorSpec,
		mixed &$pipes,
		?string $cwd=null,
		?array $envVars=null,
		?array $options=null,
	): mixed {
		return FunctionShadow::call(
			'proc_open',
			[$command, $descriptorSpec, &$pipes, $cwd, $envVars, $options]
		);
	}
}
