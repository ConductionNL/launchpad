<?php

/**
 * RdpConnectionFieldsTest
 *
 * Checking the fields of an RDP connection on a remote desktop tile.
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Service\RdpConnectionFields;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for RdpConnectionFields.
 */
class RdpConnectionFieldsTest extends TestCase {

	/**
	 * Valid fields are returned as given; empty optional fields read as
	 * empty or the default port.
	 *
	 * @return void
	 */
	public function testValidFields(): void {
		$fields = new RdpConnectionFields();

		$this->assertSame('rdp.example.org', $fields->host('rdp.example.org', 'host'));
		$this->assertSame('', $fields->optionalHost(''));
		$this->assertSame('', $fields->optionalHost(null));
		$this->assertSame('gw.example.org', $fields->optionalHost('gw.example.org'));
		$this->assertSame(3389, $fields->port(null));
		$this->assertSame(3389, $fields->port(''));
		$this->assertSame(443, $fields->port('443'));
		$this->assertSame(65535, $fields->port(65535));
		$this->assertSame('', $fields->remoteApp(''));
		$this->assertSame('||Belastingen', $fields->remoteApp('||Belastingen'));
	}//end testValidFields()

	/**
	 * Each bad field is refused with its own message.
	 *
	 * @return void
	 */
	public function testBadFieldsAreRefused(): void {
		$fields = new RdpConnectionFields();
		$cases  = [
			'The RDP host must be a host name.' => static fn () => $fields->host('bad host!', 'host'),
			'The RDP gateway must be a host name.' => static fn () => $fields->optionalHost('-gw'),
			'The RDP port must be a number from 1 to 65535.' => static fn () => $fields->port('0'),
			'The published program must be a program name such as ||Belastingen.' => static fn () => $fields->remoteApp('calc.exe; rm'),
		];

		foreach ($cases as $message => $call) {
			try {
				$call();
				$this->fail('Expected a refusal: ' . $message);
			} catch (InvalidArgumentException $exception) {
				$this->assertSame($message, $exception->getMessage());
			}
		}

		$this->expectException(InvalidArgumentException::class);
		$fields->port('70000');
	}//end testBadFieldsAreRefused()
}//end class
