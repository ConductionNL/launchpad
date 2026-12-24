<?php

/**
 * StoreOwnPublications test
 *
 * Pins the record of what this instance published to the register: a slug
 * is remembered once, junk storage reads as nothing, and the store cards of
 * own publications are marked (REQ-STORE-013).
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

use OCA\LaunchPad\Service\StoreOwnPublications;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\StoreOwnPublications::class)]
class StoreOwnPublicationsTest extends TestCase {

	/** @var string The stored list. */
	private string $stored = '[]';

	/** @var int How often the list was written. */
	private int $writes = 0;

	private function publications(): StoreOwnPublications {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn (): string => $this->stored);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored = $value;
				$this->writes++;
				return true;
			}
		);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new StoreOwnPublications(appConfig: $config, l10n: $l10n);
	}//end publications()

	public function testASlugIsRememberedOnce(): void {
		$own = $this->publications();

		$own->remember(slug: 'intranet');
		$own->remember(slug: 'intranet');

		$this->assertSame(expected: '["intranet"]', actual: $this->stored);
		$this->assertSame(expected: 1, actual: $this->writes);
	}//end testASlugIsRememberedOnce()

	public function testJunkStorageReadsAsNothing(): void {
		$this->stored = '"not a list"';

		$cards = $this->publications()->annotate(cards: [['slug' => 'intranet']]);

		$this->assertSame(expected: [['slug' => 'intranet']], actual: $cards);
	}//end testJunkStorageReadsAsNothing()

	public function testOwnPublicationsAreMarked(): void {
		$this->stored = '["intranet", ""]';

		$cards = $this->publications()->annotate(cards: [['slug' => 'intranet'], ['slug' => 'wijkteam'], []]);

		$this->assertSame(
			expected: [['slug' => 'intranet', 'ownPublication' => true, 'typeName' => 'Own publication'], ['slug' => 'wijkteam'], []],
			actual: $cards
		);
	}//end testOwnPublicationsAreMarked()
}//end class
