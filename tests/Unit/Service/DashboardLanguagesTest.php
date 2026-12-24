<?php

/**
 * DashboardLanguagesTest
 *
 * Unit tests for DashboardLanguages: the primary language first, empty and
 * duplicate codes skipped, a missing dashboard with no languages, and the
 * per-request cache that forget() clears.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardTranslation;
use OCA\LaunchPad\Db\DashboardTranslationMapper;
use OCA\LaunchPad\Service\DashboardLanguages;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\DashboardLanguages::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\DashboardTranslation::class)]
class DashboardLanguagesTest extends TestCase {

	/** @var DashboardMapper&MockObject */
	private $dashboardMapper;

	/** @var DashboardTranslationMapper&MockObject */
	private $translationMapper;

	private DashboardLanguages $languages;

	/**
	 * Fresh mappers per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->dashboardMapper   = $this->createMock(DashboardMapper::class);
		$this->translationMapper = $this->createMock(DashboardTranslationMapper::class);
		$this->languages         = new DashboardLanguages(
			dashboardMapper: $this->dashboardMapper,
			translationMapper: $this->translationMapper
		);
	}//end setUp()

	/**
	 * One language row.
	 *
	 * @param string|null $code    The language code.
	 * @param int         $primary Whether it is the primary language.
	 *
	 * @return DashboardTranslation The row.
	 */
	private function row(?string $code, int $primary=0): DashboardTranslation {
		$row = new DashboardTranslation();
		$row->setLanguageCode($code);
		$row->setIsPrimary($primary);

		return $row;
	}//end row()

	/**
	 * A dashboard with the given uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return Dashboard The dashboard.
	 */
	private function dashboard(string $uuid): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setUuid($uuid);

		return $dashboard;
	}//end dashboard()

	/**
	 * The primary language leads, codes are lowercased, and empty or repeated codes are skipped.
	 *
	 * @return void
	 */
	public function testThePrimaryLeadsAndDuplicatesAreSkipped(): void {
		$this->dashboardMapper->expects($this->once())->method('find')->with(7)->willReturn($this->dashboard('d-7'));
		$this->translationMapper->expects($this->once())
			->method('findByDashboardUuid')
			->with('d-7')
			->willReturn([
				$this->row('EN'),
				$this->row(''),
				$this->row('de'),
				$this->row('NL', 1),
				$this->row('en'),
			]);

		$this->assertSame(expected: 'nl', actual: $this->languages->primaryFor(dashboardId: 7));
		$this->assertSame(expected: ['nl', 'en', 'de'], actual: $this->languages->availableFor(dashboardId: 7));
	}//end testThePrimaryLeadsAndDuplicatesAreSkipped()

	/**
	 * Without a primary row the primary language is empty.
	 *
	 * @return void
	 */
	public function testWithoutAPrimaryRowThePrimaryIsEmpty(): void {
		$this->dashboardMapper->method('find')->willReturn($this->dashboard('d-1'));
		$this->translationMapper->method('findByDashboardUuid')->willReturn([$this->row('fr')]);

		$this->assertSame(expected: '', actual: $this->languages->primaryFor(dashboardId: 1));
		$this->assertSame(expected: ['fr'], actual: $this->languages->availableFor(dashboardId: 1));
	}//end testWithoutAPrimaryRowThePrimaryIsEmpty()

	/**
	 * A missing dashboard has no languages.
	 *
	 * @return void
	 */
	public function testAMissingDashboardHasNoLanguages(): void {
		$this->dashboardMapper->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->translationMapper->expects($this->never())->method('findByDashboardUuid');

		$this->assertSame(expected: [], actual: $this->languages->availableFor(dashboardId: 404));
		$this->assertSame(expected: '', actual: $this->languages->primaryFor(dashboardId: 404));
	}//end testAMissingDashboardHasNoLanguages()

	/**
	 * A dashboard is read once per request until forget() clears the cache.
	 *
	 * @return void
	 */
	public function testTheLanguagesAreReadOnceUntilForgotten(): void {
		$this->dashboardMapper->expects($this->exactly(2))->method('find')->willReturn($this->dashboard('d-2'));
		$this->translationMapper->expects($this->exactly(2))
			->method('findByDashboardUuid')
			->willReturnOnConsecutiveCalls([$this->row('en', 1)], [$this->row('de', 1)]);

		$this->assertSame(expected: 'en', actual: $this->languages->primaryFor(dashboardId: 2));
		$this->assertSame(expected: ['en'], actual: $this->languages->availableFor(dashboardId: 2));

		$this->languages->forget();

		$this->assertSame(expected: 'de', actual: $this->languages->primaryFor(dashboardId: 2));
	}//end testTheLanguagesAreReadOnceUntilForgotten()
}//end class
