<?php

/**
 * RdpConnectionFields
 *
 * Checks the fields of an RDP connection on a remote desktop tile: the
 * host, the optional gateway, the port and the published program. Split
 * from TileLinkValidator, which checks the launch link as a whole.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;

/**
 * The checked fields of an RDP connection; a bad field throws with a
 * message the admin can act on.
 *
 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/tasks.md#task-2
 */
class RdpConnectionFields {
	/**
	 * A published program (RemoteApp) name such as `||Belastingen`.
	 */
	private const REMOTE_APP_PATTERN = '/^(?:\|\|)?[A-Za-z0-9][A-Za-z0-9 ._()-]{0,127}$/';


	/**
	 * A host name.
	 *
	 * @param mixed  $host The value.
	 * @param string $what The field, for the message.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is not a host name.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/tasks.md#task-2
	 */
	public function host(mixed $host, string $what): string {
		if (is_string($host) === false || preg_match(TileLinkValidator::HOST_PATTERN, $host) !== 1) {
			throw new InvalidArgumentException(message: 'The RDP ' . $what . ' must be a host name.');
		}

		return $host;
	}//end host()


	/**
	 * An optional host name; empty when not given.
	 *
	 * @param mixed $host The value.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is given and not a host name.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/tasks.md#task-2
	 */
	public function optionalHost(mixed $host): string {
		if ($host === null || $host === '') {
			return '';
		}

		return $this->host(host: $host, what: 'gateway');
	}//end optionalHost()


	/**
	 * A TCP port; the RDP default when not given.
	 *
	 * @param mixed $port The value.
	 *
	 * @return int
	 *
	 * @throws InvalidArgumentException When it is not a port.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/tasks.md#task-2
	 */
	public function port(mixed $port): int {
		if ($port === null || $port === '') {
			return TileLinkValidator::DEFAULT_RDP_PORT;
		}

		if (is_int($port) === false && (is_string($port) === false || preg_match('/^\d{1,5}$/', $port) !== 1)) {
			throw new InvalidArgumentException(message: 'The RDP port must be a number from 1 to 65535.');
		}

		$port = (int)$port;
		if ($port < 1 || $port > 65535) {
			throw new InvalidArgumentException(message: 'The RDP port must be a number from 1 to 65535.');
		}

		return $port;
	}//end port()


	/**
	 * An optional published program name.
	 *
	 * @param mixed $name The value.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is given and not a program name.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/tasks.md#task-2
	 */
	public function remoteApp(mixed $name): string {
		if ($name === null || $name === '') {
			return '';
		}

		if (is_string($name) === false || preg_match(self::REMOTE_APP_PATTERN, $name) !== 1) {
			throw new InvalidArgumentException(message: 'The published program must be a program name such as ||Belastingen.');
		}

		return $name;
	}//end remoteApp()

}//end class
