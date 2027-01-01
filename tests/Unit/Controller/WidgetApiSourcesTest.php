<?php

/**
 * WidgetApiSourcesTest
 *
 * @category  Test
 * @package   Unit\Controller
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

namespace Unit\Controller;

use OCA\LaunchPad\Controller\WidgetApiSources;
use OCA\LaunchPad\Kernel\Contracts\CalendarWidgetServiceInterface;
use OCA\LaunchPad\Service\CalculatedFieldService;
use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldServerFields;
use OCA\LaunchPad\Service\NewsWidgetService;
use OCA\LaunchPad\Service\WidgetPlacementService;
use OCA\LaunchPad\Service\WidgetService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The widget API's sources: the calculated field service it falls back to and
 * the list of functions an administrator allows in calculated fields.
 */
#[CoversClass(WidgetApiSources::class)]
#[UsesClass(CalculatedFieldService::class)]
#[UsesClass(CalculatedFieldServerFields::class)]
class WidgetApiSourcesTest extends TestCase {

	/**
	 * The sources over doubles, with this app config and calculated field service.
	 *
	 * @param IAppConfig|null             $config The app config, if any.
	 * @param CalculatedFieldService|null $fields The calculated field service, if one is given.
	 *
	 * @return WidgetApiSources
	 */
	private function sources(?IAppConfig $config=null, ?CalculatedFieldService $fields=null): WidgetApiSources {
		return new WidgetApiSources(
			widgetService: $this->createStub(type: WidgetService::class),
			newsWidgetService: $this->createStub(type: NewsWidgetService::class),
			calendarService: $this->createStub(type: CalendarWidgetServiceInterface::class),
			placementService: $this->createStub(type: WidgetPlacementService::class),
			calculatedFields: $fields,
			appConfig: $config
		);
	}//end sources()

	/**
	 * An app config that holds this stored value for the allowed functions.
	 *
	 * @param string $stored The stored value.
	 *
	 * @return IAppConfig
	 */
	private function configHolding(string $stored): IAppConfig {
		$config = $this->createMock(type: IAppConfig::class);
		$config->expects($this->once())->method('getValueString')->with('launchpad', WidgetApiSources::ALLOWED_FUNCTIONS_KEY)->willReturn($stored);

		return $config;
	}//end configHolding()

	/**
	 * Without an app config every function is allowed (null), whatever is stored.
	 *
	 * @return void
	 */
	public function testNoAppConfigAllowsEveryFunction(): void {
		$this->assertNull(actual: $this->sources()->allowedFunctions());
	}//end testNoAppConfigAllowsEveryFunction()

	/**
	 * The stored list is returned in order, without empty names or values that are not names.
	 *
	 * @return void
	 */
	public function testAllowedFunctionsAreTheStoredNames(): void {
		$sources = $this->sources(config: $this->configHolding(stored: '["SUM","","AVG",7,null,"IF"]'));

		$this->assertSame(expected: ['SUM', 'AVG', 'IF'], actual: $sources->allowedFunctions());
	}//end testAllowedFunctionsAreTheStoredNames()

	/**
	 * Nothing usable stored means no restriction: null, not an empty list that would forbid everything.
	 *
	 * @param string $stored The stored value.
	 *
	 * @return void
	 */
	#[DataProvider('unusableValues')]
	public function testAnUnusableStoredValueMeansNoRestriction(string $stored): void {
		$sources = $this->sources(config: $this->configHolding(stored: $stored));

		$this->assertNull(actual: $sources->allowedFunctions());
	}//end testAnUnusableStoredValueMeansNoRestriction()

	/**
	 * Stored values that hold no function name.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function unusableValues(): array {
		return [
			'not set'          => [''],
			'not json'         => ['SUM,AVG'],
			'empty list'       => ['[]'],
			'only blanks'      => ['["",3,null]'],
			'a bare number'    => ['12'],
		];
	}//end unusableValues()

	/**
	 * The calculated field service is the one given, or a ready default when none is.
	 *
	 * @return void
	 */
	public function testTheCalculatedFieldServiceIsGivenOrDefaulted(): void {
		$given = $this->createStub(type: CalculatedFieldService::class);

		$this->assertSame(expected: $given, actual: $this->sources(fields: $given)->calculatedFields);
		$this->assertInstanceOf(expected: CalculatedFieldService::class, actual: $this->sources()->calculatedFields);
	}//end testTheCalculatedFieldServiceIsGivenOrDefaulted()
}//end class
