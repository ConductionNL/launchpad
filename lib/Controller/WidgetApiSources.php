<?php

/**
 * WidgetApiSources
 *
 * The widget, news, calendar and placement services of the widget API.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/widgets/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Kernel\Contracts\CalendarWidgetServiceInterface;
use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldAstChecker;
use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldCycleDetector;
use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldEvaluator;
use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldTypeChecker;
use OCA\LaunchPad\Service\CalculatedFieldService;
use OCA\LaunchPad\Service\NewsWidgetService;
use OCA\LaunchPad\Service\WidgetPlacementService;
use OCA\LaunchPad\Service\WidgetService;
use OCP\IAppConfig;

/**
 * The widget, news, calendar and placement services of the widget API.
 *
 * @spec openspec/specs/widgets/spec.md
 */
class WidgetApiSources {

	/**
	 * Save-time validation of calculated fields (widget-calculated-fields, task 24).
	 *
	 * @var CalculatedFieldService
	 */
	public readonly CalculatedFieldService $calculatedFields;

	/**
	 * The app-config key that restricts which calculated-field functions an expression may call
	 * on this instance: a JSON list of function names. Absent or empty allows every built-in.
	 */
	public const ALLOWED_FUNCTIONS_KEY = 'calculated_fields_allowed_functions';

	/**
	 * Constructor.
	 *
	 * @param WidgetService          $widgetService The widget service.
	 * @param NewsWidgetService      $newsWidgetService The news widget service.
	 * @param CalendarWidgetServiceInterface  $calendarService The calendar widget service (REQ-CAL-003).
	 * @param WidgetPlacementService $placementService Placement-payload validators (REQ-CONT-006).
	 * @param CalculatedFieldService|null $calculatedFields Calculated-field validation; the stateless
	 *                                                      default when not injected.
	 * @param IAppConfig|null             $appConfig        The instance's app config, for the function
	 *                                                      allowlist; every built-in when not injected.
	 */
	public function __construct(
		public readonly WidgetService $widgetService,
		public readonly NewsWidgetService $newsWidgetService,
		public readonly CalendarWidgetServiceInterface $calendarService,
		public readonly WidgetPlacementService $placementService,
		?CalculatedFieldService $calculatedFields=null,
		private readonly ?IAppConfig $appConfig=null,
	) {
		$this->calculatedFields = $calculatedFields ?? new CalculatedFieldService(
			astChecker: new CalculatedFieldAstChecker(),
			typeChecker: new CalculatedFieldTypeChecker(),
			cycleDetector: new CalculatedFieldCycleDetector(),
			evaluator: new CalculatedFieldEvaluator()
		);
	}//end __construct()

	/**
	 * The calculated-field functions this instance allows, or null for every built-in.
	 *
	 * @return list<string>|null The allowed function names.
	 *
	 * @spec openspec/specs/calculated-fields/spec.md#requirement-req-calc-009-allowlisted-function-set-with-named-signatures
	 */
	public function allowedFunctions(): ?array {
		if ($this->appConfig === null) {
			return null;
		}

		return self::functionNames(stored: $this->appConfig->getValueString(app: Application::APP_ID, key: self::ALLOWED_FUNCTIONS_KEY));
	}//end allowedFunctions()

	/**
	 * The function names of a stored JSON list, or null when it names none.
	 *
	 * @param string $stored The stored app-config value.
	 *
	 * @return list<string>|null The names.
	 */
	private static function functionNames(string $stored): ?array {
		$decoded = json_decode(json: $stored, associative: true);
		$names   = array_values(array_filter((array) $decoded, static fn ($name): bool => is_string($name) === true && $name !== ''));

		if ($names === []) {
			return null;
		}

		return $names;
	}//end functionNames()
}//end class
