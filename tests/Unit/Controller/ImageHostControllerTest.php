<?php

/**
 * ImageHostControllerTest
 *
 * REQ-IMG-006: administrators read and replace the image host allow-list;
 * a list holding something other than host names is refused with 400.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\ImageHostController;
use OCA\LaunchPad\Service\AllowedSitesService;
use OCA\LaunchPad\Service\ImageHostService;
use OCA\LaunchPad\Settings\LaunchPadAdmin;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The image-hosts routes as an alias of the allowed websites with purpose Embed.
 */
#[Small]
class ImageHostControllerTest extends TestCase {

	/**
	 * The stored app config values.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * The controller under test.
	 *
	 * @var ImageHostController
	 */
	private ImageHostController $controller;

	/**
	 * Build the controller over an in-memory allowed websites list.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $this->stored[$key] ?? $default
		);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
		$this->stored[AllowedSitesService::CONFIG_KEY] = json_encode(value: [
			['host' => 'images.example.com', 'embed' => true, 'fetch' => false],
			['host' => 'feeds.example.net', 'embed' => true, 'fetch' => true],
			['host' => 'api.example.org', 'embed' => false, 'fetch' => true],
		]);

		$this->controller = new ImageHostController(
			request: $this->createMock(originalClassName: IRequest::class),
			imageHosts: new ImageHostService(appConfig: $config),
		);
	}//end setUp()

	/**
	 * Show answers the hosts that carry purpose Embed.
	 *
	 * @return void
	 */
	public function testShowAnswersTheEmbedHosts(): void {
		$response = $this->controller->show();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['hosts' => ['images.example.com', 'feeds.example.net']], actual: $response->getData());
	}//end testShowAnswersTheEmbedHosts()

	/**
	 * Update replaces the Embed hosts and keeps every Fetch purpose.
	 *
	 * @return void
	 */
	public function testUpdateReplacesTheEmbedHostsAndKeepsFetch(): void {
		$response = $this->controller->update(hosts: ['Cdn.example.com', 'images.example.com', ' ']);

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['hosts' => ['images.example.com', 'cdn.example.com']], actual: $response->getData());
		$this->assertSame(
			expected: [
				['host' => 'images.example.com', 'embed' => true, 'fetch' => false],
				['host' => 'feeds.example.net', 'embed' => false, 'fetch' => true],
				['host' => 'api.example.org', 'embed' => false, 'fetch' => true],
				['host' => 'cdn.example.com', 'embed' => true, 'fetch' => false],
			],
			actual: json_decode(json: $this->stored[AllowedSitesService::CONFIG_KEY], associative: true)
		);
	}//end testUpdateReplacesTheEmbedHostsAndKeepsFetch()

	/**
	 * An entry with a scheme is refused with 400 and the list is unchanged.
	 *
	 * @return void
	 */
	public function testUpdateRefusesAnEntryThatIsNotAHostWith400(): void {
		$before = $this->stored[AllowedSitesService::CONFIG_KEY];

		$response = $this->controller->update(hosts: ['images.example.com', 'https://example.com']);

		$this->assertSame(expected: 400, actual: $response->getStatus());
		$this->assertStringContainsString(needle: '"https://example.com"', haystack: $response->getData()['message']);
		$this->assertSame(expected: $before, actual: $this->stored[AllowedSitesService::CONFIG_KEY]);
	}//end testUpdateRefusesAnEntryThatIsNotAHostWith400()

	/**
	 * Both routes are for launchpad administrators only.
	 *
	 * @return void
	 */
	public function testBothEndpointsAreAdminOnly(): void {
		foreach (['show', 'update'] as $method) {
			$reflection = new ReflectionMethod(objectOrMethod: ImageHostController::class, method: $method);
			$attributes = $reflection->getAttributes(name: AuthorizedAdminSetting::class);
			$this->assertCount(expectedCount: 1, haystack: $attributes, message: $method);
			$this->assertSame(expected: [LaunchPadAdmin::class], actual: $attributes[0]->getArguments(), message: $method);
		}
	}//end testBothEndpointsAreAdminOnly()
}//end class
