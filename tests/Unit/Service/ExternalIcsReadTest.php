<?php

/**
 * ExternalIcsReadTest
 *
 * One external feed read returns its body, or the reason it was refused or
 * could not be fetched; a redirect target is checked like any other address.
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
use OCA\LaunchPad\Service\AllowedSitesService;
use OCA\LaunchPad\Service\CalendarWidgetService;
use OCA\LaunchPad\Service\ExternalIcsRead;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/admin-settings/spec.md#scenario-a-redirect-to-a-private-address
 */
#[CoversClass(ExternalIcsRead::class)]
#[UsesClass(\OCA\LaunchPad\Exception\BlockedSiteException::class)]
#[UsesClass(\OCA\LaunchPad\Service\AllowedSitesService::class)]
#[UsesClass(\OCA\LaunchPad\Service\BlockedSiteReason::class)]
class ExternalIcsReadTest extends TestCase {
	/**
	 * Builds the reader around a calendar service double.
	 *
	 * @param CalendarWidgetService $calendars The calendar service double.
	 * @param string                $mode      The stored allowed-sites mode.
	 * @param LoggerInterface|null  $logger    The logger, a stub when null.
	 *
	 * @return ExternalIcsRead The reader.
	 */
	private function reader(CalendarWidgetService $calendars, string $mode='', ?LoggerInterface $logger=null): ExternalIcsRead {
		$config = $this->createStub(type: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => match ($key) {
				AllowedSitesService::MODE_KEY => $mode,
				default => $default,
			}
		);

		return new ExternalIcsRead(
			calendars: $calendars,
			appConfig: $config,
			logger: ($logger ?? $this->createStub(type: LoggerInterface::class))
		);
	}//end reader()

	/**
	 * A fetched body is returned with nothing blocked.
	 *
	 * @return void
	 */
	public function testBodyIsReturnedWhenTheFetchWorks(): void {
		$calendars = $this->createStub(type: CalendarWidgetService::class);
		$calendars->method('fetchIcsBody')->willReturn('BEGIN:VCALENDAR');

		$result = $this->reader(calendars: $calendars)->bodyOrRefusal(url: 'https://example.org/a.ics');

		$this->assertSame(expected: ['body' => 'BEGIN:VCALENDAR', 'blocked' => []], actual: $result);
	}//end testBodyIsReturnedWhenTheFetchWorks()

	/**
	 * A refused redirect names the host and reason and gives no body.
	 *
	 * @return void
	 */
	public function testRefusedRedirectReportsTheBlockedTarget(): void {
		$calendars = $this->createStub(type: CalendarWidgetService::class);
		$calendars->method('fetchIcsBody')->willThrowException(new BlockedSiteException(reason: 'blocked-private', host: '10.0.0.5'));

		$result = $this->reader(calendars: $calendars)->bodyOrRefusal(url: 'https://example.org/a.ics');

		$this->assertSame(expected: 'external: redirect refused https://example.org/a.ics', actual: $result['failure']);
		$this->assertSame(expected: [['host' => '10.0.0.5', 'reason' => 'blocked-private']], actual: $result['blocked']);
		$this->assertArrayNotHasKey(key: 'body', array: $result);
	}//end testRefusedRedirectReportsTheBlockedTarget()

	/**
	 * Any other failure is logged and reported without a blocked entry.
	 *
	 * @return void
	 */
	public function testOtherFailureIsLoggedAndReportedAsFetchFailed(): void {
		$calendars = $this->createStub(type: CalendarWidgetService::class);
		$calendars->method('fetchIcsBody')->willThrowException(new RuntimeException('timeout'));
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'timeout')
		);

		$result = $this->reader(calendars: $calendars, logger: $logger)->bodyOrRefusal(url: 'https://example.org/a.ics');

		$this->assertSame(expected: ['failure' => 'external: fetch failed https://example.org/a.ics', 'blocked' => []], actual: $result);
	}//end testOtherFailureIsLoggedAndReportedAsFetchFailed()

	/**
	 * A target that passes the URL check and the allow list is not blocked.
	 *
	 * @return void
	 */
	public function testAllowedTargetHasNoReason(): void {
		$calendars = $this->createStub(type: CalendarWidgetService::class);
		$calendars->method('checkAllowList')->willReturn(true);
		$calendars->method('validateUrl')->willReturn(true);

		$this->assertNull(actual: $this->reader(calendars: $calendars)->reasonFor(target: 'https://example.org/a.ics'));
	}//end testAllowedTargetHasNoReason()

	/**
	 * A target off the allow list is blocked with the reason for the stored mode.
	 *
	 * @return void
	 */
	public function testTargetOffTheAllowListIsBlockedWithTheModeReason(): void {
		$calendars = $this->createStub(type: CalendarWidgetService::class);
		$calendars->method('checkAllowList')->willReturn(false);
		$calendars->method('validateUrl')->willReturn(true);

		$listed = $this->reader(calendars: $calendars, mode: AllowedSitesService::MODE_LIST)->reasonFor(target: 'https://other.example/a.ics');
		$none   = $this->reader(calendars: $calendars, mode: AllowedSitesService::MODE_NONE)->reasonFor(target: 'https://other.example/a.ics');

		$this->assertSame(expected: ['host' => 'other.example', 'reason' => AllowedSitesService::REASON_HOST_NOT_ALLOWED], actual: $listed);
		$this->assertSame(expected: ['host' => 'other.example', 'reason' => AllowedSitesService::REASON_SITES_NONE], actual: $none);
	}//end testTargetOffTheAllowListIsBlockedWithTheModeReason()
}//end class
