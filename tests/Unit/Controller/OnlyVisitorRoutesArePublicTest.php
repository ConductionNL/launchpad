<?php

/**
 * Only the routes that exist to serve visitors without an account are public
 * (platform-baseline REQ-PLB-001): every other LaunchPad page and API route
 * needs a signed-in Nextcloud user. The test walks every controller in
 * lib/Controller and pins the full list of methods that carry #[PublicPage]
 * or the @PublicPage annotation, so a new public route has to be named here
 * on purpose.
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

use OCP\AppFramework\Http\Attribute\PublicPage;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The public routes are exactly the visitor routes.
 */
class OnlyVisitorRoutesArePublicTest extends TestCase {

	/**
	 * The visitor routes: public share, start page, kiosk, embed, public live
	 * widgets, health check and the OpenAPI document.
	 *
	 * @var list<string>
	 */
	private const VISITOR_ROUTES = [
		'EmbedController::data',
		'EmbedController::render',
		'EmbedSdkController::bundle',
		'HealthController::index',
		'KioskController::render',
		'KioskController::renderEntry',
		'OpenApiController::show',
		'PageController::publicShare',
		'PageController::start',
		'PublicShareController::show',
		'PublicShareController::unlock',
		'PublicWidgetController::kiosk',
		'PublicWidgetController::share',
	];

	/**
	 * Every public controller method, by attribute or by annotation.
	 *
	 * @return list<string> `Controller::method`, sorted.
	 */
	private function publicMethods(): array {
		$found = [];
		$dir   = __DIR__ . '/../../../lib/Controller';
		foreach (glob(pattern: $dir . '/*.php') as $file) {
			$class = 'OCA\\LaunchPad\\Controller\\' . basename(path: $file, suffix: '.php');
			if (class_exists(class: $class) === false) {
				continue;
			}

			$reflection = new ReflectionClass(objectOrClass: $class);
			foreach ($reflection->getMethods(filter: ReflectionMethod::IS_PUBLIC) as $method) {
				if ($method->getDeclaringClass()->getName() !== $class) {
					continue;
				}

				$byAttribute  = $method->getAttributes(name: PublicPage::class) !== [];
				$byAnnotation = str_contains(haystack: (string) $method->getDocComment(), needle: '@PublicPage');
				if ($byAttribute === true || $byAnnotation === true) {
					$found[] = $reflection->getShortName() . '::' . $method->getName();
				}
			}
		}

		sort(array: $found);
		return $found;
	}//end publicMethods()

	/**
	 * The controllers are found at all, so an empty list cannot pass.
	 *
	 * @return void
	 */
	public function testTheControllersAreInspected(): void {
		$this->assertGreaterThan(expected: 100, actual: count(value: glob(pattern: __DIR__ . '/../../../lib/Controller/*.php')));
		$this->assertNotSame(expected: [], actual: $this->publicMethods());
	}//end testTheControllersAreInspected()

	/**
	 * Only the visitor routes carry PublicPage.
	 *
	 * @return void
	 */
	public function testOnlyTheVisitorRoutesArePublic(): void {
		$this->assertSame(expected: self::VISITOR_ROUTES, actual: $this->publicMethods());
	}//end testOnlyTheVisitorRoutesArePublic()

	/**
	 * Each public method is a registered route.
	 *
	 * @return void
	 */
	public function testEveryPublicMethodIsARoute(): void {
		$routes = include __DIR__ . '/../../../appinfo/routes.php';
		$names  = array_merge(
			array_column(array: $routes['routes'] ?? [], column_key: 'name'),
			array_column(array: $routes['ocs'] ?? [], column_key: 'name')
		);

		foreach (self::VISITOR_ROUTES as $entry) {
			[$controller, $method] = explode(separator: '::', string: $entry);
			$route = lcfirst(string: substr(string: $controller, offset: 0, length: -strlen(string: 'Controller'))) . '#' . $method;
			$this->assertContains(needle: $route, haystack: $names, message: $entry);
		}
	}//end testEveryPublicMethodIsARoute()
}//end class
