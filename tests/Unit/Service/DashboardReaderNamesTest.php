<?php

/**
 * DashboardReaderNames unit tests (REQ-DASH-045, dashboard-language-content).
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

use OCA\LaunchPad\Db\DashboardTranslation;
use OCA\LaunchPad\Db\DashboardTranslationMapper;
use OCA\LaunchPad\Service\DashboardReaderNames;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class DashboardReaderNamesTest extends TestCase {
	/**
	 * @var DashboardTranslationMapper&MockObject
	 */
	private $translationMapper;

	/**
	 * A mocked mapper per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->translationMapper = $this->createMock(originalClassName: DashboardTranslationMapper::class);
	}//end setUp()

	/**
	 * The names in the reader's language, by UUID; an empty name is left out (REQ-DASH-045).
	 *
	 * @return void
	 */
	public function testNamesInLanguageSkipsEmptyNames(): void {
		$vandaag = new DashboardTranslation();
		$vandaag->setDashboardUuid('uuid-1');
		$vandaag->setName('Vandaag');
		$empty = new DashboardTranslation();
		$empty->setDashboardUuid('uuid-2');
		$empty->setName('');

		$this->translationMapper
			->expects($this->once())
			->method('findByDashboardUuidsAndLanguage')
			->with(['uuid-1', 'uuid-2'], 'nl_NL')
			->willReturn([$vandaag, $empty]);

		$names = new DashboardReaderNames(translationMapper: $this->translationMapper);
		$this->assertSame(
			expected: ['uuid-1' => 'Vandaag'],
			actual: $names->namesInLanguage(dashboardUuids: ['uuid-1', 'uuid-2'], language: 'nl_NL')
		);
	}//end testNamesInLanguageSkipsEmptyNames()
}//end class
