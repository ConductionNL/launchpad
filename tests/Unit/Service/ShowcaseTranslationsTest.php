<?php

/**
 * ShowcaseTranslations test
 *
 * Pins which manifest translations become translation rows of an installed
 * showcase dashboard (REQ-DEMO-013).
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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\DemoSeedVariants;
use OCA\LaunchPad\Service\ShowcaseTranslations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\ShowcaseTranslations::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
class ShowcaseTranslationsTest extends TestCase {

	private function dashboard(): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setUuid('dash-1');
		$dashboard->setName('Werkplek');
		$dashboard->setDescription('Alles op een plek');
		return $dashboard;
	}//end dashboard()

	public function testAManifestWithoutTranslationsWritesNothing(): void {
		$variants = $this->createMock(DemoSeedVariants::class);
		$variants->expects($this->never())->method('write');

		$translations = new ShowcaseTranslations(variants: $variants);
		$translations->write(manifest: [], dashboard: $this->dashboard(), lang: 'nl');
		$translations->write(manifest: ['showcaseTranslations' => []], dashboard: $this->dashboard(), lang: 'nl');
		$translations->write(manifest: ['showcaseTranslations' => 'en'], dashboard: $this->dashboard(), lang: 'nl');
	}//end testAManifestWithoutTranslationsWritesNothing()

	public function testNamelessCodelessAndPrimaryTranslationsAreSkipped(): void {
		$variants = $this->createMock(DemoSeedVariants::class);
		$variants->expects($this->once())->method('write')->with(
			'dash-1',
			[
				'nl' => ['name' => 'Werkplek', 'description' => 'Alles op een plek', 'isPrimary' => true],
				'en' => ['name' => 'Workplace', 'description' => null, 'isPrimary' => false],
				'de' => ['name' => 'Arbeitsplatz', 'description' => 'Alles an einem Ort', 'isPrimary' => false],
			]
		);

		(new ShowcaseTranslations(variants: $variants))->write(
			manifest: ['showcaseTranslations' => [
				'en' => ['name' => 'Workplace', 'description' => 42],
				'de' => ['name' => 'Arbeitsplatz', 'description' => 'Alles an einem Ort'],
				'fr' => ['name' => ''],
				'nl' => ['name' => 'Overschreven'],
				0    => ['name' => 'No code'],
			]],
			dashboard: $this->dashboard(),
			lang: 'nl'
		);
	}//end testNamelessCodelessAndPrimaryTranslationsAreSkipped()
}//end class
