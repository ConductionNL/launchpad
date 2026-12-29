<?php

/**
 * SiteRefusalTest
 *
 * @category  Test
 * @package   Unit\Service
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

use OCA\LaunchPad\Service\AllowedSitesService;
use OCA\LaunchPad\Service\SiteRefusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Why a website is refused under an allowed-websites mode: none refuses all,
 * a listed host passes, allow-all passes any https URL, the rest is blocked.
 *
 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-a-refused-website-says-why-req-aset-024
 */
#[CoversClass(SiteRefusal::class)]
#[UsesClass(AllowedSitesService::class)]
class SiteRefusalTest extends TestCase {

	/**
	 * A URL without a host is refused as not allowed, whatever the mode.
	 *
	 * @return void
	 */
	public function testAUrlWithoutAHostIsRefused(): void {
		$refusal = new SiteRefusal();

		foreach ([AllowedSitesService::MODE_ALL, AllowedSitesService::MODE_LIST] as $mode) {
			$this->assertSame(
				expected: AllowedSitesService::REASON_HOST_NOT_ALLOWED,
				actual: $refusal->forMode(mode: $mode, url: 'not a url', listed: true),
				message: $mode
			);
		}
	}//end testAUrlWithoutAHostIsRefused()

	/**
	 * Mode none refuses everything, a listed host included.
	 *
	 * @return void
	 */
	public function testNoneRefusesEverything(): void {
		$this->assertSame(
			expected: AllowedSitesService::REASON_SITES_NONE,
			actual: (new SiteRefusal())->forMode(mode: AllowedSitesService::MODE_NONE, url: 'https://example.org/a', listed: true)
		);
	}//end testNoneRefusesEverything()

	/**
	 * A listed host passes under the list mode and under allow-all, over http too.
	 *
	 * @return void
	 */
	public function testAListedHostPasses(): void {
		$refusal = new SiteRefusal();

		$this->assertNull(actual: $refusal->forMode(mode: AllowedSitesService::MODE_LIST, url: 'http://example.org/a', listed: true));
		$this->assertNull(actual: $refusal->forMode(mode: AllowedSitesService::MODE_ALL, url: 'http://example.org/a', listed: true));
	}//end testAListedHostPasses()

	/**
	 * Allow-all passes an unlisted https URL but not an unlisted http one.
	 *
	 * @return void
	 */
	public function testAllowAllPassesOnlyHttpsForUnlistedHosts(): void {
		$refusal = new SiteRefusal();

		$this->assertNull(actual: $refusal->forMode(mode: AllowedSitesService::MODE_ALL, url: 'HTTPS://Other.example/x', listed: false));
		$this->assertSame(
			expected: AllowedSitesService::REASON_HOST_NOT_ALLOWED,
			actual: $refusal->forMode(mode: AllowedSitesService::MODE_ALL, url: 'http://other.example/x', listed: false)
		);
	}//end testAllowAllPassesOnlyHttpsForUnlistedHosts()

	/**
	 * Under the list mode an unlisted host is blocked, even over https.
	 *
	 * @return void
	 */
	public function testAnUnlistedHostIsBlockedUnderTheListMode(): void {
		$this->assertSame(
			expected: AllowedSitesService::REASON_HOST_NOT_ALLOWED,
			actual: (new SiteRefusal())->forMode(mode: AllowedSitesService::MODE_LIST, url: 'https://other.example/x', listed: false)
		);
	}//end testAnUnlistedHostIsBlockedUnderTheListMode()

	/**
	 * The host is read in lower case, and is empty when the URL has none.
	 *
	 * @return void
	 */
	public function testHostOfLowerCasesAndTreatsAMissingHostAsEmpty(): void {
		$refusal = new SiteRefusal();

		$this->assertSame(expected: 'example.org', actual: $refusal->hostOf(url: 'https://Example.ORG:8443/a?b=c'));
		$this->assertSame(expected: '', actual: $refusal->hostOf(url: '/relative/path'));
		$this->assertSame(expected: '', actual: $refusal->hostOf(url: ''));
	}//end testHostOfLowerCasesAndTreatsAMissingHostAsEmpty()
}//end class
