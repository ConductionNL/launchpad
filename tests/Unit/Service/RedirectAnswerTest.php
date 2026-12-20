<?php

/**
 * RedirectAnswerTest
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Exception\BlockedSiteException;
use OCA\LaunchPad\Service\RedirectAnswer;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A redirect answer is refused, with the target's reason when it has one.
 *
 * @spec openspec/specs/admin-settings/spec.md#scenario-a-redirect-to-a-private-address
 */
class RedirectAnswerTest extends TestCase {
	/**
	 * A 2xx and a 4xx pass without asking for a reason.
	 *
	 * @return void
	 */
	public function testANonRedirectPasses(): void {
		foreach ([200, 404] as $status) {
			$answer = new RedirectAnswer(
				reasonFor: function (): never {
					$this->fail(message: 'asked a reason for a non-redirect');
				}
			);
			$answer->refuse(response: $this->answer(status: $status, location: 'http://127.0.0.1/'), url: 'https://feeds.example.net/ics');
		}

		$this->addToAssertionCount(count: 1);
	}//end testANonRedirectPasses()

	/**
	 * The target's reason becomes the refusal; without one it is a plain failure.
	 *
	 * @return void
	 */
	public function testARedirectIsRefused(): void {
		$asked = [];
		try {
			$answer = new RedirectAnswer(
				reasonFor: static function (string $target) use (&$asked): array {
					$asked[] = $target;
					return ['host' => '127.0.0.1', 'reason' => 'blocked-private'];
				}
			);
			$answer->refuse(response: $this->answer(status: 302, location: 'http://127.0.0.1:8080/'), url: 'https://feeds.example.net/ics');
			$this->fail(message: 'The redirect was not refused');
		} catch (BlockedSiteException $exception) {
			$this->assertSame(expected: ['blocked-private', '127.0.0.1'], actual: [$exception->reason, $exception->host]);
		}

		$this->assertSame(expected: ['http://127.0.0.1:8080/'], actual: $asked);

		$this->expectException(exception: RuntimeException::class);
		(new RedirectAnswer(reasonFor: static fn (string $target): ?array => null))->refuse(
			response: $this->answer(status: 307, location: 'https://cdn.example.net/ics'),
			url: 'https://feeds.example.net/ics'
		);
	}//end testARedirectIsRefused()

	/**
	 * A relative Location resolves on the asked URL's scheme, host and port.
	 *
	 * @return void
	 */
	public function testTheTargetOfARelativeLocation(): void {
		$answer = new RedirectAnswer(reasonFor: static fn (): ?array => null);

		$this->assertSame(expected: 'https://feeds.example.net:8443/elsewhere.ics', actual: $answer->target(location: '/elsewhere.ics', url: 'https://feeds.example.net:8443/ics'));
		$this->assertSame(expected: 'http://10.0.0.5/', actual: $answer->target(location: ' http://10.0.0.5/ ', url: 'https://feeds.example.net/ics'));
		$this->assertSame(expected: '', actual: $answer->target(location: '', url: 'https://feeds.example.net/ics'));
	}//end testTheTargetOfARelativeLocation()

	/**
	 * An answer with a status and a Location header.
	 *
	 * @param int    $status   The status.
	 * @param string $location The Location header.
	 *
	 * @return IResponse
	 */
	private function answer(int $status, string $location): IResponse {
		$response = $this->createMock(originalClassName: IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getHeader')->willReturnMap([['Location', $location]]);

		return $response;
	}//end answer()
}//end class
