<?php

/**
 * DemoSeedCatalogueLinksTest
 *
 * A seed tile that links to a path on the demo host, such as /openproject/,
 * becomes a catalogue entry with the full address on this instance.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\AnnouncementMapper;
use OCA\LaunchPad\Db\CatalogueApp;
use OCA\LaunchPad\Service\CatalogueService;
use OCA\LaunchPad\Service\DemoSeedContent;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * Catalogue links of seed tiles.
 */
class DemoSeedCatalogueLinksTest extends TestCase {
	/**
	 * A path becomes a full address on this instance; a full address and an
	 * app stay as written.
	 *
	 * @return void
	 */
	public function testAPathBecomesAnAddressOnThisInstance(): void {
		$written   = [];
		$catalogue = $this->createMock(originalClassName: CatalogueService::class);
		$catalogue->method('listAll')->willReturn([]);
		$catalogue->method('create')->willReturnCallback(function (array $input) use (&$written): CatalogueApp {
			$written[$input['name']] = [$input['linkType'], $input['linkValue']];
			return new CatalogueApp();
		});
		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $url): string => 'https://demo.test' . $url);

		$content = new DemoSeedContent(
			catalogue: $catalogue,
			announcements: $this->createMock(originalClassName: AnnouncementMapper::class),
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			urlGenerator: $urls
		);
		$content->seedCatalogue(tiles: [
			'projects' => ['name' => 'OpenProject', 'url' => '/openproject/'],
			'outside'  => ['name' => 'Outside', 'url' => 'https://example.org/'],
			'files'    => ['name' => 'Files', 'appId' => 'files', 'url' => '/index.php/apps/files/'],
		]);

		$this->assertSame(
			expected: [
				'OpenProject' => ['url', 'https://demo.test/openproject/'],
				'Outside'     => ['url', 'https://example.org/'],
				'Files'       => ['app', 'files'],
			],
			actual: $written
		);
	}//end testAPathBecomesAnAddressOnThisInstance()
}//end class
