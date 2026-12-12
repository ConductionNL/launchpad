<?php

/**
 * A pass-through dns_get_record() for OCA\LaunchPad\Service, so a test can
 * answer a lookup without the network. Loaded by the bootstrap before any
 * lib class runs, because PHP caches where an unqualified call resolves on
 * its first execution. Inactive unless DnsShadow::$answer is set.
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

namespace OCA\LaunchPad\Tests\Support {

	/**
	 * The switch of the shadow.
	 */
	final class DnsShadow {

		/**
		 * What the lookup answers per host name; null passes every lookup to the real DNS.
		 *
		 * @var (callable(string): (array|false))|null
		 */
		public static $answer = null;

		/**
		 * The hosts looked up while an answer was set.
		 *
		 * @var list<string>
		 */
		public static array $asked = [];

		/**
		 * Back to the real DNS.
		 *
		 * @return void
		 */
		public static function reset(): void {
			self::$answer = null;
			self::$asked  = [];
		}//end reset()
	}//end class
}

namespace OCA\LaunchPad\Service {

	use OCA\LaunchPad\Tests\Support\DnsShadow;

	if (function_exists('OCA\\LaunchPad\\Service\\dns_get_record') === false) {
		/**
		 * Shadow of \dns_get_record().
		 *
		 * @param string $hostname The host.
		 * @param int    $type     The record types.
		 *
		 * @return array|false
		 */
		function dns_get_record(string $hostname, int $type=DNS_ANY): array|false {
			if (DnsShadow::$answer === null) {
				return \dns_get_record($hostname, $type);
			}

			DnsShadow::$asked[] = $hostname;

			return (DnsShadow::$answer)($hostname);
		}
	}
}
