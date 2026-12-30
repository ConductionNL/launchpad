<?php

/**
 * StoreOpenLinksTest
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/store-page-board-sync/specs/dashboard-store/spec.md#requirement-req-store-011-an-installed-template-opens-instead-of-installing-again
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\StoreOpenLinks;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The address an installed store item opens: the dashboard's deep link when it has a slug path,
 * the workspace itself when it has none, and no address when the dashboard is gone.
 *
 * @spec openspec/changes/store-page-board-sync/specs/dashboard-store/spec.md#requirement-req-store-011-an-installed-template-opens-instead-of-installing-again
 */
#[CoversClass(StoreOpenLinks::class)]
class StoreOpenLinksTest extends TestCase {

	/**
	 * A route builder that writes the route and its arguments into the address.
	 *
	 * @return IURLGenerator
	 */
	private function urls(): IURLGenerator {
		$urls = $this->createStub(type: IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(
			static function (string $routeName, array $arguments=[]): string {
				$address = '/' . $routeName;
				if ($arguments !== []) {
					$address .= '?' . http_build_query(data: $arguments);
				}

				return $address;
			}
		);

		return $urls;
	}//end urls()

	/**
	 * Links over a tree that answers the given path, or throws when it is null.
	 *
	 * @param string|null $path The slug path the tree computes; null makes it throw.
	 *
	 * @return StoreOpenLinks
	 */
	private function links(?string $path): StoreOpenLinks {
		$tree = $this->createStub(type: DashboardTreeService::class);
		if ($path === null) {
			$tree->method('computePath')->willThrowException(new RuntimeException(message: 'gone'));
		} else {
			$tree->method('computePath')->willReturn($path);
		}

		return new StoreOpenLinks(urls: $this->urls(), tree: $tree);
	}//end links()

	/**
	 * A dashboard with a slug path opens at its deep link, without the outer slashes.
	 *
	 * @return void
	 */
	public function testDashboardWithASlugPathOpensAtItsDeepLink(): void {
		$this->assertSame(
			expected: '/launchpad.page.deepLink?deepLink=team%2Fsales',
			actual: $this->links(path: '/team/sales/')->openUrl(uuid: 'dash-1')
		);
	}//end testDashboardWithASlugPathOpensAtItsDeepLink()

	/**
	 * A dashboard with an empty path opens the workspace itself.
	 *
	 * @return void
	 */
	public function testDashboardWithoutASlugPathOpensTheWorkspace(): void {
		$this->assertSame(expected: '/launchpad.page.index', actual: $this->links(path: '')->openUrl(uuid: 'dash-1'));
		$this->assertSame(expected: '/launchpad.page.index', actual: $this->links(path: '/')->openUrl(uuid: 'dash-1'));
	}//end testDashboardWithoutASlugPathOpensTheWorkspace()

	/**
	 * A blank uuid has no address, and the tree is not asked.
	 *
	 * @return void
	 */
	public function testBlankUuidHasNoAddress(): void {
		$tree = $this->createMock(type: DashboardTreeService::class);
		$tree->expects($this->never())->method('computePath');

		$links = new StoreOpenLinks(urls: $this->urls(), tree: $tree);

		$this->assertSame(expected: '', actual: $links->openUrl(uuid: ''));
	}//end testBlankUuidHasNoAddress()

	/**
	 * A dashboard the tree cannot resolve has no address instead of an error.
	 *
	 * @return void
	 */
	public function testDashboardTheTreeCannotResolveHasNoAddress(): void {
		$this->assertSame(expected: '', actual: $this->links(path: null)->openUrl(uuid: 'dash-gone'));
	}//end testDashboardTheTreeCannotResolveHasNoAddress()
}//end class
