<?php

/**
 * Signed in once, no second prompt (platform-baseline REQ-PLB-001): the
 * workspace route asks Nextcloud's own session and nothing more. It needs no
 * admin, no password confirmation and no strict cookie of its own, and the
 * route that serves the app root is that action, so a person who signed in
 * through the organisation's identity provider gets the workspace at once.
 *
 * @category Tests
 * @package  OCA\LaunchPad\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/platform-baseline/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Controller;

use OCA\LaunchPad\Controller\PageController;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\StrictCookiesRequired;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The workspace asks for no sign-in step of LaunchPad's own.
 */
class SignedInOnceTest extends TestCase {

	/**
	 * The workspace action needs only a signed-in user: no admin, no password
	 * confirmation, no strict cookies, and it is no public page either.
	 *
	 * @return void
	 */
	public function testTheWorkspaceNeedsOnlyTheNextcloudSession(): void {
		$index = new ReflectionMethod(objectOrMethod: PageController::class, method: 'index');

		$this->assertCount(expectedCount: 1, haystack: $index->getAttributes(name: NoAdminRequired::class));
		$this->assertSame(expected: [], actual: $index->getAttributes(name: PasswordConfirmationRequired::class));
		$this->assertSame(expected: [], actual: $index->getAttributes(name: StrictCookiesRequired::class));
		$this->assertSame(expected: [], actual: $index->getAttributes(name: PublicPage::class));
	}//end testTheWorkspaceNeedsOnlyTheNextcloudSession()

	/**
	 * The app root `/apps/launchpad/` is served by that action.
	 *
	 * @return void
	 */
	public function testTheAppRootIsTheWorkspaceAction(): void {
		$routes = require dirname(__DIR__, 3).'/appinfo/routes.php';
		$root   = array_values(
			array_filter(
				$routes['routes'],
				static fn (array $route): bool => ($route['url'] ?? '') === '/' && strtoupper($route['verb'] ?? 'GET') === 'GET'
			)
		);

		$this->assertCount(expectedCount: 1, haystack: $root);
		$this->assertSame(expected: 'page#index', actual: $root[0]['name']);
	}//end testTheAppRootIsTheWorkspaceAction()
}//end class
