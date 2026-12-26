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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\TileLaunchSettings::class)]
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

	/**
	 * Scheme lists that are refused, and the message.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function refusedSchemeLists(): array {
		return [
			'not a list'     => ['ssh', 'tileAllowedSchemes must be a list of at most 50 schemes.'],
			'too many'       => [array_fill(0, 51, 'ssh'), 'tileAllowedSchemes must be a list of at most 50 schemes.'],
			'not a string'   => [[42], 'The scheme "" is not a lower-case URL scheme.'],
			'upper case'     => [['SSH'], 'The scheme "SSH" is not a lower-case URL scheme.'],
			'forbidden'      => [['javascript:'], 'The scheme "javascript" is never allowed on a tile.'],
		];
	}//end refusedSchemeLists()

	#[DataProvider('refusedSchemeLists')]
	public function testSchemeListsAreRefused(mixed $input, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		(new TileLaunchSettings())->schemes(input: $input);
	}//end testSchemeListsAreRefused()

	public function testSchemesAreTrimmedStrippedOfTheColonAndDeduplicated(): void {
		$this->assertSame(
			expected: ['ssh', 'ms-word'],
			actual: (new TileLaunchSettings())->schemes(input: [' ssh: ', 'ms-word', 'ssh'])
		);
	}//end testSchemesAreTrimmedStrippedOfTheColonAndDeduplicated()

	public function testAStoredSchemeListIsValidatedOnRead(): void {
		$settings = new TileLaunchSettings();

		$this->assertSame(expected: ['ssh'], actual: $settings->stored(setting: 'schemes', stored: ['ssh:']));
		$this->assertSame(expected: [], actual: $settings->stored(setting: 'schemes', stored: ['file']));
	}//end testAStoredSchemeListIsValidatedOnRead()

	/**
	 * Single templates that are refused, and the message.
	 *
	 * @return array<string, array{0: array<string, string>, 1: string}>
	 */
	public static function refusedTemplates(): array {
		$url = self::TEMPLATE['urlTemplate'];
		$needs = 'must be an https address containing {appId} once.';
		return [
			'bad key'          => [['key' => 'Portal!', 'name' => 'P', 'urlTemplate' => $url], 'The launch template key "Portal!" must be lower-case letters, digits and hyphens.'],
			'empty name'       => [['key' => 'portal', 'name' => ' ', 'urlTemplate' => $url], 'The launch template "portal" needs a name of at most 100 characters.'],
			'long name'        => [['key' => 'portal', 'name' => str_repeat('a', 101), 'urlTemplate' => $url], 'The launch template "portal" needs a name of at most 100 characters.'],
			'no placeholder'   => [['key' => 'portal', 'name' => 'P', 'urlTemplate' => 'https://sso.example.nl/'], 'The launch template "portal" ' . $needs],
			'two placeholders' => [['key' => 'portal', 'name' => 'P', 'urlTemplate' => 'https://sso.example.nl/{appId}/{appId}'], 'The launch template "portal" ' . $needs],
			'too long'         => [['key' => 'portal', 'name' => 'P', 'urlTemplate' => 'https://sso.example.nl/{appId}' . str_repeat('a', 2048)], 'The launch template "portal" ' . $needs],
			'other braces'     => [['key' => 'portal', 'name' => 'P', 'urlTemplate' => 'https://sso.example.nl/{appId}/{user}'], 'The launch template "portal" ' . $needs],
			'not https'        => [['key' => 'portal', 'name' => 'P', 'urlTemplate' => 'http://sso.example.nl/{appId}'], 'The launch template "portal" ' . $needs],
			'credentials'      => [['key' => 'portal', 'name' => 'P', 'urlTemplate' => 'https://u:p@sso.example.nl/{appId}'], 'The launch template "portal" ' . $needs],
			'user name only'   => [['key' => 'portal', 'name' => 'P', 'urlTemplate' => 'https://u@sso.example.nl/{appId}'], 'The launch template "portal" ' . $needs],
			'no host'          => [['key' => 'portal', 'name' => 'P', 'urlTemplate' => 'https:///{appId}'], 'The launch template "portal" ' . $needs],
		];
	}//end refusedTemplates()

	/**
	 * @param array<string, string> $entry
	 */
	#[DataProvider('refusedTemplates')]
	public function testTemplatesAreRefused(array $entry, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		(new TileLaunchSettings())->templates(input: [$entry]);
	}//end testTemplatesAreRefused()
}//end class
