<?php

/**
 * StartPageReaderTextsTest
 *
 * Unit tests for which dashboards the reader texts apply to: only the
 * start page of the default group, and only for a reader who cannot edit.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\StartPageReaderTexts;
use OCA\LaunchPad\Service\StartPageWidgetSeeds;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

class StartPageReaderTextsTest extends TestCase {
	private function dashboard(string $slug, string $groupId): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setSlug($slug);
		$dashboard->setGroupId($groupId);
		$dashboard->setName('Today');

		return $dashboard;
	}

	private function texts(): StartPageReaderTexts {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:' . $text);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);

		return new StartPageReaderTexts(l10nFactory: $factory);
	}

	public function testTheStartPageOfTheDefaultGroupIsTranslatedForAReader(): void {
		$out = $this->texts()->forReader(
			dashboard: $this->dashboard(slug: StartPageWidgetSeeds::SLUG, groupId: Dashboard::DEFAULT_GROUP_ID),
			mayChange: false
		);

		$this->assertSame('nl:Today', $out['name']);
	}

	public function testOtherDashboardsAndEditorsGetNoReaderTexts(): void {
		$texts = $this->texts();
		$this->assertSame([], $texts->forReader(dashboard: $this->dashboard(slug: StartPageWidgetSeeds::SLUG, groupId: 'sales'), mayChange: false));
		$this->assertSame([], $texts->forReader(dashboard: $this->dashboard(slug: 'news', groupId: Dashboard::DEFAULT_GROUP_ID), mayChange: false));
		$this->assertSame([], $texts->forReader(dashboard: $this->dashboard(slug: StartPageWidgetSeeds::SLUG, groupId: Dashboard::DEFAULT_GROUP_ID), mayChange: true));
	}

	public function testPlacementsOfOtherDashboardsStayAsStored(): void {
		$placements = [['title' => 'Mine']];
		$out = $this->texts()->placementsForReader(
			dashboard: $this->dashboard(slug: 'news', groupId: Dashboard::DEFAULT_GROUP_ID),
			placements: $placements,
			mayChange: false
		);

		$this->assertSame($placements, $out);
	}
}
