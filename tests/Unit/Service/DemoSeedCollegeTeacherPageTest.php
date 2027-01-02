<?php

/**
 * DemoSeedCollegeTeacherPageTest
 *
 * The teacher's start page of the zuiddrecht-college-boards seed: who lands on
 * it and what it shows, as the "A teacher opens launchpad" scenario states.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2027 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * Reads the `docent` dashboard of the zuiddrecht-college-boards seed.
 */
class DemoSeedCollegeTeacherPageTest extends TestCase {

	/**
	 * The `docent` dashboard of the seed.
	 *
	 * @return array<string, mixed>
	 */
	private static function teacherPage(): array {
		$file = __DIR__ . '/../../../data/demo-seed/zuiddrecht-college-boards.json';
		$data = json_decode(json: (string)file_get_contents($file), associative: true);
		foreach ($data['dashboards'] as $dashboard) {
			if ($dashboard['key'] === 'docent') {
				return $dashboard;
			}
		}

		self::fail(message: 'No docent dashboard in zuiddrecht-college-boards');
	}//end teacherPage()

	/**
	 * Teachers vo-docent-03 and vo-docent-12 get Mijn werkdag as their page, shared with the instructors' group.
	 *
	 * @return void
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function testTheTeachersLandOnMijnWerkdag(): void {
		$page = self::teacherPage();

		$this->assertSame(expected: 'Mijn werkdag', actual: $page['name']);
		$this->assertSame(expected: 'group_shared', actual: $page['type']);
		$this->assertSame(expected: 'instructors', actual: $page['group']);
		$this->assertContains(needle: 'vo-docent-03', haystack: $page['defaultFor']);
		$this->assertContains(needle: 'vo-docent-12', haystack: $page['defaultFor']);
	}//end testTheTeachersLandOnMijnWerkdag()

	/**
	 * The page shows Vandaag eerst, then the Mijn werk section, then Van de school.
	 *
	 * @return void
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function testTheTeacherPageShowsVandaagEerstMijnWerkAndVanDeSchool(): void {
		$widgets = self::teacherPage()['widgets'];
		$order = [];
		foreach ($widgets as $widget) {
			$label = ($widget['customTitle'] ?? ($widget['content']['title'] ?? null));
			if ($widget['widgetId'] === 'section-heading') {
				$label = $widget['content']['title'];
			}

			if (in_array(needle: $label, haystack: ['Vandaag eerst', 'Mijn werk', 'Van de school'], strict: true) === true) {
				$order[] = [$label, $widget['gridY']];
			}
		}

		$this->assertSame(expected: ['Vandaag eerst', 'Mijn werk', 'Van de school'], actual: array_column($order, 0));
		$this->assertTrue(condition: $order[0][1] < $order[1][1] && $order[1][1] < $order[2][1]);
	}//end testTheTeacherPageShowsVandaagEerstMijnWerkAndVanDeSchool()
}//end class
