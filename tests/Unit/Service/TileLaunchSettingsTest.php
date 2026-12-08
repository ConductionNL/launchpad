<?php

/**
 * TileLaunchSettings test
 *
 * Pins the validation of the single-sign-on launch templates (REQ-TLT-003)
 * and that a stored list that no longer validates reads as empty.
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

use InvalidArgumentException;
use OCA\LaunchPad\Service\TileLaunchSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\LaunchPad\Service\TileLaunchSettings
 */
class TileLaunchSettingsTest extends TestCase {

	private const TEMPLATE = ['key' => 'portal', 'name' => 'Portal', 'urlTemplate' => 'https://sso.example.nl/launch/{appId}'];

	/**
	 * Template lists that are refused, and the message.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function refusedTemplateLists(): array {
		return [
			'not a list'      => ['portal', 'ssoLaunchTemplates must be a list of at most 50 templates.'],
			'too many'        => [array_fill(0, 51, self::TEMPLATE), 'ssoLaunchTemplates must be a list of at most 50 templates.'],
			'entry no array'  => [['portal'], 'A launch template must have a key, a name and an address.'],
			'key used twice'  => [[self::TEMPLATE, self::TEMPLATE], 'The launch template key "portal" is used twice.'],
		];
	}//end refusedTemplateLists()

	#[DataProvider('refusedTemplateLists')]
	public function testTemplateListsAreRefused(mixed $input, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		(new TileLaunchSettings())->templates(input: $input);
	}//end testTemplateListsAreRefused()

	public function testAValidListIsTrimmedAndKept(): void {
		$this->assertSame(
			expected: [self::TEMPLATE],
			actual: (new TileLaunchSettings())->templates(input: [['key' => ' portal ', 'name' => ' Portal ', 'urlTemplate' => self::TEMPLATE['urlTemplate']]])
		);
	}//end testAValidListIsTrimmedAndKept()

	public function testAStoredListThatNoLongerValidatesReadsAsEmpty(): void {
		$settings = new TileLaunchSettings();

		$this->assertSame(expected: [], actual: $settings->stored(setting: 'templates', stored: ['portal']));
		$this->assertSame(expected: [self::TEMPLATE], actual: $settings->stored(setting: 'templates', stored: [self::TEMPLATE]));
		$this->assertSame(expected: [], actual: $settings->stored(setting: 'templates', stored: null));
	}//end testAStoredListThatNoLongerValidatesReadsAsEmpty()
}//end class
