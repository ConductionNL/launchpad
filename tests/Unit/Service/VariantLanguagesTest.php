<?php

/**
 * VariantLanguagesTest
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\DashboardTranslation;
use OCA\LaunchPad\Service\VariantLanguages;
use PHPUnit\Framework\TestCase;

/**
 * The primary and available languages of a dashboard's translation rows.
 *
 * @covers \OCA\LaunchPad\Service\VariantLanguages
 * @uses   \OCA\LaunchPad\Db\DashboardTranslation
 *
 * @spec openspec/specs/widget-texts-per-language/spec.md#requirement-the-primary-language-is-the-primary-variant-req-wtl-002
 */
class VariantLanguagesTest extends TestCase {

	/**
	 * A translation row.
	 *
	 * @param string $code    The language code.
	 * @param int    $primary 1 for the primary row.
	 *
	 * @return DashboardTranslation
	 */
	private static function row(string $code, int $primary=0): DashboardTranslation {
		$row = new DashboardTranslation();
		$row->setLanguageCode($code);
		$row->setIsPrimary($primary);

		return $row;
	}//end row()

	/**
	 * The primary goes first; codes are lower case and listed once; a row without a code is skipped.
	 *
	 * @return void
	 */
	public function testThePrimaryComesFirstAndEachCodeOnce(): void {
		$languages = VariantLanguages::fromRows(
			variants: [self::row(code: 'EN'), self::row(code: ''), self::row(code: 'de'), self::row(code: 'nl', primary: 1), self::row(code: 'DE')]
		);

		$this->assertSame(expected: ['primaryLanguage' => 'nl', 'availableLanguages' => ['nl', 'en', 'de']], actual: $languages);
	}//end testThePrimaryComesFirstAndEachCodeOnce()

	/**
	 * Without rows, or without a primary row, there is no primary language.
	 *
	 * @return void
	 */
	public function testWithoutAPrimaryRowThereIsNoPrimary(): void {
		$this->assertSame(expected: ['primaryLanguage' => '', 'availableLanguages' => []], actual: VariantLanguages::fromRows(variants: []));
		$this->assertSame(
			expected: ['primaryLanguage' => '', 'availableLanguages' => ['en', 'fr']],
			actual: VariantLanguages::fromRows(variants: [self::row(code: 'en'), self::row(code: 'fr')])
		);
	}//end testWithoutAPrimaryRowThereIsNoPrimary()
}//end class
