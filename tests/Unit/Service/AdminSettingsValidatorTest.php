<?php

/**
 * AdminSettingsValidator test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-update-admin-settings-req-aset-002
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Service\AdminSettingsValidator;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The two core settings are range checked, and a boolean setting that arrives as anything else is named.
 */
#[CoversClass(AdminSettingsValidator::class)]
class AdminSettingsValidatorTest extends TestCase {

	/**
	 * Settings that are absent, or inside the allowed values, pass.
	 *
	 * @param array<string, mixed> $settings The settings.
	 *
	 * @return void
	 */
	#[DataProvider('validCoreSettings')]
	public function testValidCoreSettingsPass(array $settings): void {
		(new AdminSettingsValidator())->assertValidCoreSettings(settings: $settings);

		$this->addToAssertionCount(count: 1);
	}//end testValidCoreSettingsPass()

	/**
	 * The settings that must pass.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function validCoreSettings(): array {
		return [
			'nothing given'      => [[]],
			'view only'          => [['defaultPermLevel' => 'view_only']],
			'add only'           => [['defaultPermLevel' => 'add_only']],
			'full'               => [['defaultPermLevel' => 'full']],
			'fewest columns'     => [['defaultGridCols' => 1]],
			'most columns'       => [['defaultGridCols' => 24]],
			'explicit nulls'     => [['defaultPermLevel' => null, 'defaultGridCols' => null]],
		];
	}//end validCoreSettings()

	/**
	 * A permission level outside the three is refused, and the message lists the three.
	 *
	 * @return void
	 */
	public function testUnknownPermissionLevelIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'defaultPermLevel must be one of view_only, add_only, full');

		(new AdminSettingsValidator())->assertValidCoreSettings(settings: ['defaultPermLevel' => 'admin']);
	}//end testUnknownPermissionLevelIsRefused()

	/**
	 * A column count outside 1 to 24, or not a whole number, is refused.
	 *
	 * @param mixed $columns The column count.
	 *
	 * @return void
	 */
	#[DataProvider('invalidColumnCounts')]
	public function testInvalidColumnCountIsRefused(mixed $columns): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'defaultGridCols must be a whole number from 1 to 24');

		(new AdminSettingsValidator())->assertValidCoreSettings(settings: ['defaultGridCols' => $columns]);
	}//end testInvalidColumnCountIsRefused()

	/**
	 * The column counts that must be refused.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function invalidColumnCounts(): array {
		return [
			'zero'         => [0],
			'negative'     => [-3],
			'one too many' => [25],
			'a string'     => ['12'],
			'a float'      => [12.0],
		];
	}//end invalidColumnCounts()

	/**
	 * With no boolean setting given, or only real booleans in any spelling, no parameter is named.
	 *
	 * @return void
	 */
	public function testNoParameterIsNamedWhenAllAreBooleans(): void {
		$request = $this->requestWith(params: [
			'allowUserDash'  => 'true',
			'allowMultiDash' => '0',
			'defaultAppEnabled' => false,
			'filterTelemetryEnabled' => 1,
		]);

		$this->assertNull(actual: (new AdminSettingsValidator())->firstNonBooleanParam(request: $request));
	}//end testNoParameterIsNamedWhenAllAreBooleans()

	/**
	 * The first setting in the validator's order whose raw value is not a boolean is named.
	 *
	 * @return void
	 */
	public function testTheFirstNonBooleanParameterIsNamed(): void {
		$request = $this->requestWith(params: [
			'allowUserDash'         => 'true',
			'allowUserDashboards'   => 'maybe',
			'defaultAppEnabled'     => 'yes',
		]);

		$this->assertSame(expected: 'allowUserDashboards', actual: (new AdminSettingsValidator())->firstNonBooleanParam(request: $request));
	}//end testTheFirstNonBooleanParameterIsNamed()

	/**
	 * A request that answers the given parameters and null for the rest.
	 *
	 * @param array<string, mixed> $params The raw parameters.
	 *
	 * @return IRequest
	 */
	private function requestWith(array $params): IRequest {
		$request = $this->createMock(type: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default=null) => ($params[$key] ?? $default)
		);

		return $request;
	}//end requestWith()
}//end class
