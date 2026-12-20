<?php

/**
 * A browser without a Nextcloud session that opens /apps/launchpad/ gets
 * Nextcloud's own login page (platform-baseline REQ-PLB-001): the workspace
 * routes and the dashboard read carry no #[PublicPage], so Nextcloud's
 * security middleware redirects to the login before LaunchPad runs and no
 * page or dashboard data is sent.
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/platform-baseline/spec.md#requirement-launchpad-has-no-login-of-its-own-req-plb-001
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\DashboardApiController;
use OCA\LaunchPad\Controller\PageController;
use OCP\AppFramework\Http\Attribute\PublicPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The workspace and its dashboard read are for signed-in users only.
 */
class SignedOutVisitorGoesToLoginTest extends TestCase {

	/**
	 * The routes a signed-out visitor reaches when opening the app.
	 *
	 * @return array<string, array{0: string, 1: class-string, 2: string}>
	 */
	public static function workspaceRoutes(): array {
		return [
			'the app root'     => ['page#index', PageController::class, 'index'],
			'a deep link'      => ['page#deepLink', PageController::class, 'deepLink'],
			'the dashboard read' => ['dashboardApi#list', DashboardApiController::class, 'list'],
		];
	}//end workspaceRoutes()

	/**
	 * The route exists and is not public, by attribute or by annotation.
	 *
	 * @param string       $route  The route name in appinfo/routes.php.
	 * @param class-string $class  The controller.
	 * @param string       $method The route method.
	 *
	 * @return void
	 */
	#[DataProvider('workspaceRoutes')]
	public function testNextcloudAsksForTheLoginFirst(string $route, string $class, string $method): void {
		$routes = include __DIR__ . '/../../../appinfo/routes.php';
		$names  = array_column(array: $routes['routes'], column_key: 'name');
		$this->assertContains(needle: $route, haystack: $names);

		$reflection = new ReflectionMethod(objectOrMethod: $class, method: $method);
		$this->assertSame(expected: [], actual: $reflection->getAttributes(name: PublicPage::class), message: $route);
		$this->assertStringNotContainsString(
			needle: '@PublicPage',
			haystack: (string) $reflection->getDocComment(),
			message: $route
		);
	}//end testNextcloudAsksForTheLoginFirst()

	/**
	 * Opening /apps/launchpad/ is the page#index route.
	 *
	 * @return void
	 */
	public function testTheAppRootIsTheWorkspacePage(): void {
		$routes = include __DIR__ . '/../../../appinfo/routes.php';
		$root   = array_values(
			array: array_filter(
				array: $routes['routes'],
				callback: static fn (array $r): bool => $r['url'] === '/' && ($r['verb'] ?? 'GET') === 'GET'
			)
		);

		$this->assertCount(expectedCount: 1, haystack: $root);
		$this->assertSame(expected: 'page#index', actual: $root[0]['name']);
	}//end testTheAppRootIsTheWorkspacePage()
}//end class
