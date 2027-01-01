<?php

/**
 * WidgetApiController items endpoint attributes test
 *
 * The widget items endpoint is fetched asynchronously by the dashboard, so it
 * must skip the CSRF check, and it is open to every signed-in user.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/widgets/spec.md#scenario-widget-items-endpoint-requires-no-csrf
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\WidgetApiController;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The attributes the widget items route is served under.
 */
#[CoversClass(WidgetApiController::class)]
class WidgetApiControllerItemsAttributesTest extends TestCase {

	/**
	 * The items endpoint carries NoCSRFRequired and NoAdminRequired.
	 *
	 * @return void
	 */
	public function testTheItemsEndpointSkipsTheCsrfCheckAndIsOpenToEveryUser(): void {
		$method = new ReflectionMethod(WidgetApiController::class, 'getItems');

		$csrf  = $method->getAttributes(NoCSRFRequired::class);
		$admin = $method->getAttributes(NoAdminRequired::class);

		$this->assertCount(expectedCount: 1, haystack: $csrf, message: 'async loading needs NoCSRFRequired');
		$this->assertCount(expectedCount: 1, haystack: $admin, message: 'a signed-in user, not only an admin, loads items');
	}//end testTheItemsEndpointSkipsTheCsrfCheckAndIsOpenToEveryUser()
}//end class
