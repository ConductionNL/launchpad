<?php

/**
 * DemoSeedService retire / source-language test
 *
 * Pins retireShowcases() (only installed bundled showcases are uninstalled,
 * and reported) and the source-language fallback of a seed without one.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\DemoSeedContent;
use OCA\LaunchPad\Service\DemoSeedParts;
use OCA\LaunchPad\Service\DemoSeedPublishing;
use OCA\LaunchPad\Service\DemoSeedService;
use OCA\LaunchPad\Service\DemoShowcasesService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\DemoSeedService::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
class DemoSeedServiceRetireTest extends TestCase {

	public function testOnlyInstalledBundledShowcasesAreRetired(): void {
		$installed = [DemoShowcasesService::BUNDLED_IDS[0], DemoShowcasesService::BUNDLED_IDS[2]];
		$showcases = $this->createMock(originalClassName: DemoShowcasesService::class);
		$showcases->method('getInstalledUuid')->willReturnCallback(
			static fn (string $showcaseId): string => in_array($showcaseId, $installed, true) ? 'uuid-' . $showcaseId : ''
		);
		$uninstalled = [];
		$showcases->expects($this->exactly(2))->method('uninstallShowcase')->willReturnCallback(
			static function (string $showcaseId) use (&$uninstalled): void {
				$uninstalled[] = $showcaseId;
			}
		);

		$service = new DemoSeedService(
			parts: $this->createMock(originalClassName: DemoSeedParts::class),
			content: $this->createMock(originalClassName: DemoSeedContent::class),
			showcases: $showcases,
			appManager: $this->createMock(originalClassName: IAppManager::class),
			publishing: $this->createMock(originalClassName: DemoSeedPublishing::class)
		);

		$this->assertSame(expected: $installed, actual: $service->retireShowcases());
		$this->assertSame(expected: $installed, actual: $uninstalled);
	}//end testOnlyInstalledBundledShowcasesAreRetired()

	public function testASeedWithoutLanguageIsEnglish(): void {
		$this->assertSame(expected: 'en', actual: DemoSeedService::sourceLanguage(seed: []));
		$this->assertSame(expected: 'en', actual: DemoSeedService::sourceLanguage(seed: ['language' => '  ']));
		$this->assertSame(expected: 'nl', actual: DemoSeedService::sourceLanguage(seed: ['language' => 'nl_NL']));
	}//end testASeedWithoutLanguageIsEnglish()
}//end class
