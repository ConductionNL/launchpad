<?php

/**
 * ResyncFollowUpsTest
 *
 * Unit tests for ResyncFollowUps::recordTemplateVersion(): the version a
 * re-synced copy gets is authored by the template, and its publication is
 * stamped with the administrator who ran it or, without one, the template.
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
use OCA\LaunchPad\Db\DashboardVersion;
use OCA\LaunchPad\Service\DashboardPublicationService;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCA\LaunchPad\Service\PersonalLayerService;
use OCA\LaunchPad\Service\ResyncFollowUps;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\ResyncFollowUps::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\DashboardVersion::class)]
class ResyncFollowUpsTest extends TestCase {

	/**
	 * Follow-ups over a version service that writes the given version.
	 *
	 * @param DashboardPublicationService $publication The publication double.
	 * @param Dashboard                   $copy        The copy expected.
	 * @param DashboardVersion            $version     The version written.
	 *
	 * @return ResyncFollowUps
	 */
	private function followUps(DashboardPublicationService $publication, Dashboard $copy, DashboardVersion $version): ResyncFollowUps {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters=[]): string => vsprintf($text, $parameters));
		$versions = $this->createMock(DashboardVersionService::class);
		$versions->expects($this->once())
			->method('captureSnapshot')
			->with($copy, 'Template Intranet', ['note' => 'Updated from the template', 'explicit' => true])
			->willReturn($version);

		return new ResyncFollowUps(
			personalLayers: $this->createMock(PersonalLayerService::class),
			l10n: $l10n,
			versions: $versions,
			publication: $publication
		);
	}//end followUps()

	/**
	 * Without an administrator the template itself publishes the version.
	 *
	 * @return void
	 */
	public function testWithoutAPublisherTheTemplatePublishes(): void {
		$copy    = new Dashboard();
		$version = new DashboardVersion();
		$publication = $this->createMock(DashboardPublicationService::class);
		$publication->expects($this->once())->method('afterSave')->with($copy, $version, 'Template Intranet', true);

		$this->followUps(publication: $publication, copy: $copy, version: $version)
			->recordTemplateVersion(copy: $copy, templateName: ' Intranet ', publish: true);
	}//end testWithoutAPublisherTheTemplatePublishes()

	/**
	 * With an administrator, the version is stamped with them.
	 *
	 * @return void
	 */
	public function testTheAdministratorPublishes(): void {
		$copy    = new Dashboard();
		$version = new DashboardVersion();
		$publication = $this->createMock(DashboardPublicationService::class);
		$publication->expects($this->once())->method('afterSave')->with($copy, $version, 'admin1', false);

		$this->followUps(publication: $publication, copy: $copy, version: $version)
			->recordTemplateVersion(copy: $copy, templateName: 'Intranet', publisherId: 'admin1');
	}//end testTheAdministratorPublishes()
}//end class
