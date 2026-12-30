<?php

/**
 * DemoSeedShipped Test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Service\DemoSeedFolder;
use OCA\LaunchPad\Service\DemoSeedShipped;
use OCA\LaunchPad\Service\DemoSeedTranslation;
use OCA\LaunchPad\Support\WidgetTexts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The shipped seed and translation files.
 * @uses \OCA\LaunchPad\Service\DemoSeedFolder
 * @uses \OCA\LaunchPad\Service\DemoSeedTranslation
 * @uses \OCA\LaunchPad\Support\WidgetTexts
 */
#[CoversClass(DemoSeedShipped::class)]
#[UsesClass(DemoSeedFolder::class)]
#[UsesClass(DemoSeedTranslation::class)]
#[UsesClass(WidgetTexts::class)]
class DemoSeedShippedTest extends TestCase {

	/**
	 * A seed id that is not shipped is refused, and so is one that tries to leave the folder.
	 *
	 * @return void
	 */
	public function testAnUnknownSeedIsRefused(): void {
		foreach (['no-such-seed', '../composer'] as $seedId) {
			try {
				DemoSeedShipped::seed(seedId: $seedId);
				$this->fail(message: 'The seed ' . $seedId . ' was read.');
			} catch (InvalidArgumentException $e) {
				$this->assertStringContainsString(needle: 'Unknown demo seed ' . $seedId, haystack: $e->getMessage());
			}
		}
	}//end testAnUnknownSeedIsRefused()

	/**
	 * A shipped seed decodes to its definition.
	 *
	 * @return void
	 */
	public function testAShippedSeedIsDecoded(): void {
		$seed = DemoSeedShipped::seed(seedId: 'kvk-boards');
		$this->assertArrayHasKey(key: 'users', array: $seed);
	}//end testAShippedSeedIsDecoded()

	/**
	 * An unknown seed has no translation, and a shipped one yields the texts of the language asked for.
	 *
	 * @return void
	 */
	public function testTranslation(): void {
		$shipped = new DemoSeedShipped();
		$this->assertSame(expected: ['language' => '', 'strings' => []], actual: $shipped->translation(seedId: 'no-such-seed', language: 'en'));

		$english = $shipped->translation(seedId: 'kvk-boards', language: 'en');
		$this->assertNotSame(expected: '', actual: $english['language']);
		$this->assertNotSame(expected: [], actual: $english['strings']);
	}//end testTranslation()

	/**
	 * The translations a seed ships exclude its own source language.
	 *
	 * @return void
	 */
	public function testShippedTranslationsLeaveOutTheSourceLanguage(): void {
		$shipped = new DemoSeedShipped();
		$this->assertSame(expected: [], actual: $shipped->shippedTranslations(seedId: 'kvk-boards', source: 'en'));
		$this->assertArrayHasKey(key: 'en', array: $shipped->shippedTranslations(seedId: 'kvk-boards', source: 'nl'));
	}//end testShippedTranslationsLeaveOutTheSourceLanguage()
}//end class
