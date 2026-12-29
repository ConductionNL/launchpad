<?php

/**
 * DemoSeedCatalogue unit test.
 *
 * Reads the shipped seed files in data/demo-seed/: an unknown seed is refused
 * or answers no translation, a translation file is matched by language, and the
 * shipped translations leave out the seed's own language.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests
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

use InvalidArgumentException;
use OCA\LaunchPad\Service\DemoSeedCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * The shipped demo seed files, read through DemoSeedCatalogue.
 */
class DemoSeedCatalogueTest extends TestCase {

	/**
	 * An unknown seed is refused, and answers no translation.
	 *
	 * @return void
	 */
	public function testAnUnknownSeedIsRefusedAndHasNoTranslation(): void {
		$catalogue = new DemoSeedCatalogue();

		$this->assertSame(expected: ['language' => '', 'strings' => []], actual: $catalogue->translation(seedId: 'no-such-seed', language: 'nl'));

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Unknown demo seed no-such-seed');
		$catalogue->definition(seedId: 'no-such-seed');
	}//end testAnUnknownSeedIsRefusedAndHasNoTranslation()

	/**
	 * A translation file is matched by language and its strings come back as strings.
	 *
	 * @return void
	 */
	public function testATranslationIsMatchedByLanguage(): void {
		$translation = (new DemoSeedCatalogue())->translation(seedId: 'frankendesk-boards', language: 'nl');

		$this->assertSame(expected: 'nl', actual: $translation['language']);
		$this->assertNotSame(expected: [], actual: $translation['strings']);
		$this->assertSame(expected: array_map(callback: 'strval', array: $translation['strings']), actual: $translation['strings']);
	}//end testATranslationIsMatchedByLanguage()

	/**
	 * The shipped translations leave out the source language.
	 *
	 * @return void
	 */
	public function testShippedTranslationsLeaveOutTheSourceLanguage(): void {
		$catalogue = new DemoSeedCatalogue();

		$this->assertSame(expected: ['nl'], actual: array_keys(array: $catalogue->shippedTranslations(seedId: 'frankendesk-boards', source: 'en')));
		$this->assertSame(expected: [], actual: $catalogue->shippedTranslations(seedId: 'frankendesk-boards', source: 'nl'));
	}//end testShippedTranslationsLeaveOutTheSourceLanguage()

	/**
	 * A known seed's definition is its decoded file.
	 *
	 * @return void
	 */
	public function testAKnownSeedDecodesItsDefinition(): void {
		$seed = (new DemoSeedCatalogue())->definition(seedId: 'frankendesk-boards');

		$this->assertSame(expected: 'frankendesk-boards', actual: $seed['seedId']);
		$this->assertSame(expected: 'en', actual: $seed['language']);
	}//end testAKnownSeedDecodesItsDefinition()
}//end class
