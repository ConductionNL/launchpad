<?php

/**
 * NewsMetadataFilterTest
 *
 * The News widget's metadata filter (REQ-NEWS-007).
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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Service\MetadataService;
use OCA\LaunchPad\Service\NewsMetadataFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(NewsMetadataFilter::class)]
class NewsMetadataFilterTest extends TestCase {

	private const FILTER = ['fieldKey' => 'department', 'value' => 'marketing'];

	private function filter(array $values, ?LoggerInterface $logger = null): NewsMetadataFilter {
		$dashboard = new Dashboard();
		$dashboard->setUuid('dash-7');
		$dashboards = $this->createMock(DashboardMapper::class);
		$dashboards->method('find')->with(7)->willReturn($dashboard);
		$metadata = $this->createMock(MetadataService::class);
		$metadata->method('getMetadataForDashboard')->with('dash-7')->willReturn($values);

		return new NewsMetadataFilter(
			metadata: $metadata,
			dashboards: $dashboards,
			logger: ($logger ?? $this->createMock(LoggerInterface::class))
		);
	}//end filter()

	public function testPassesWhenTheDashboardValueMatches(): void {
		$this->assertTrue(condition: $this->filter(values: ['department' => 'marketing'])->passes(dashboardId: 7, metadataFilter: self::FILTER));
	}//end testPassesWhenTheDashboardValueMatches()

	public function testFailsWhenTheValueDiffersOrIsMissing(): void {
		$this->assertFalse(condition: $this->filter(values: ['department' => 'sales'])->passes(dashboardId: 7, metadataFilter: self::FILTER));
		$this->assertFalse(condition: $this->filter(values: [])->passes(dashboardId: 7, metadataFilter: self::FILTER));
	}//end testFailsWhenTheValueDiffersOrIsMissing()

	public function testFailsWithoutTheMetadataStore(): void {
		$filter = new NewsMetadataFilter(
			metadata: null,
			dashboards: null,
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertFalse(condition: $filter->passes(dashboardId: 7, metadataFilter: self::FILTER));
	}//end testFailsWithoutTheMetadataStore()

	public function testFailsAndWarnsWhenTheDashboardCannotBeRead(): void {
		$dashboards = $this->createMock(DashboardMapper::class);
		$dashboards->method('find')->willThrowException(new RuntimeException('gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$filter = new NewsMetadataFilter(
			metadata: $this->createMock(MetadataService::class),
			dashboards: $dashboards,
			logger: $logger
		);

		$this->assertFalse(condition: $filter->passes(dashboardId: 7, metadataFilter: self::FILTER));
	}//end testFailsAndWarnsWhenTheDashboardCannotBeRead()
}//end class
