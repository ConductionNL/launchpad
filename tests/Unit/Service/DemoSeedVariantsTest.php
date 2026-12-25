<?php

/**
 * DemoSeedVariants test
 *
 * Pins how the demo seed brings a dashboard's translation rows to exactly
 * one row per seeded language (REQ-DEMO-013).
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

use OCA\LaunchPad\Db\DashboardTranslation;
use OCA\LaunchPad\Db\DashboardTranslationMapper;
use OCA\LaunchPad\Service\DemoSeedVariants;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\DemoSeedVariants::class)]
#[UsesClass(\OCA\LaunchPad\Db\DashboardTranslation::class)]
class DemoSeedVariantsTest extends TestCase {

	/**
	 * A translation row of the dashboard.
	 *
	 * @param string $code The language code.
	 *
	 * @return DashboardTranslation
	 */
	private function row(string $code): DashboardTranslation {
		$row = new DashboardTranslation();
		$row->setDashboardUuid('dash-1');
		$row->setLanguageCode($code);
		$row->setName('old '.$code);
		return $row;
	}//end row()

	/**
	 * Without variants the rows are not read, removed or written.
	 *
	 * @return void
	 */
	public function testNoVariantsTouchesNoRow(): void {
		$mapper = $this->createMock(DashboardTranslationMapper::class);
		$mapper->expects($this->never())->method('findByDashboardUuid');
		$mapper->expects($this->never())->method('delete');
		$mapper->expects($this->never())->method('update');
		$mapper->expects($this->never())->method('insert');

		(new DemoSeedVariants(mapper: $mapper))->write(uuid: 'dash-1', variants: []);
	}//end testNoVariantsTouchesNoRow()

	/**
	 * Rows of other languages and duplicates are removed, a kept row updated
	 * and a missing language inserted.
	 *
	 * @return void
	 */
	public function testRowsAreBroughtToOnePerSeededLanguage(): void {
		$nl        = $this->row(code: 'nl');
		$duplicate = $this->row(code: 'nl');
		$fr        = $this->row(code: 'fr');

		$mapper = $this->createMock(DashboardTranslationMapper::class);
		$mapper->expects($this->once())->method('findByDashboardUuid')->with('dash-1')->willReturn([$nl, $duplicate, $fr]);
		$deleted = [];
		$mapper->expects($this->exactly(2))->method('delete')->willReturnCallback(
			static function (DashboardTranslation $row) use (&$deleted): DashboardTranslation {
				$deleted[] = $row;
				return $row;
			}
		);
		$mapper->expects($this->once())->method('update')->with($this->identicalTo($nl))->willReturnArgument(0);
		$inserted = null;
		$mapper->expects($this->once())->method('insert')->willReturnCallback(
			static function (DashboardTranslation $row) use (&$inserted): DashboardTranslation {
				$inserted = $row;
				return $row;
			}
		);

		(new DemoSeedVariants(mapper: $mapper))->write(
			uuid: 'dash-1',
			variants: [
				'nl' => ['name' => 'Werkplek', 'description' => 'Alles op een plek', 'isPrimary' => true],
				'en' => ['name' => 'Workplace', 'description' => null, 'isPrimary' => false],
			]
		);

		$this->assertSame([$duplicate, $fr], $deleted);
		$this->assertSame('Werkplek', $nl->getName());
		$this->assertSame(1, $nl->getIsPrimary());
		$this->assertInstanceOf(DashboardTranslation::class, $inserted);
		$this->assertSame(['dash-1', 'en', 'Workplace', 0], [$inserted->getDashboardUuid(), $inserted->getLanguageCode(), $inserted->getName(), $inserted->getIsPrimary()]);
	}//end testRowsAreBroughtToOnePerSeededLanguage()
}//end class
