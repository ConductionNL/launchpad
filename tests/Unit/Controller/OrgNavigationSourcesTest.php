<?php

/**
 * OrgNavigationSources test
 *
 * Pins the persisted organisation-menu position: an allowed value is
 * answered as stored, anything else reads as the default (REQ-ONAV-004).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\OrgNavigationSources;
use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Service\OrgNavigationService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Controller\OrgNavigationSources::class)]
class OrgNavigationSourcesTest extends TestCase {

	/**
	 * Stored values and the position they read as.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function storedPositions(): array {
		return [
			'left'      => ['left', 'left'],
			'right'     => ['right', 'right'],
			'top'       => ['top', 'top'],
			'hidden'    => ['hidden', 'hidden'],
			'unknown'   => ['bottom', 'hidden'],
			'case'      => ['Left', 'hidden'],
			'non-string' => [1, 'hidden'],
			'null'      => [null, 'hidden'],
		];
	}//end storedPositions()

	#[DataProvider('storedPositions')]
	public function testPositionReadsTheSettingOrTheDefault(mixed $stored, string $expected): void {
		$settings = $this->createMock(originalClassName: AdminSettingMapper::class);
		$settings->expects($this->once())->method('getValue')
			->with('org_navigation_position', 'hidden')
			->willReturn($stored);
		$service = $this->createMock(originalClassName: OrgNavigationService::class);

		$sources = new OrgNavigationSources(service: $service, settings: $settings);

		$this->assertSame(expected: $expected, actual: $sources->position());
		$this->assertSame(expected: $service, actual: $sources->service);
	}//end testPositionReadsTheSettingOrTheDefault()
}//end class
