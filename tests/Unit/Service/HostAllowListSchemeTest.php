<?php

/**
 * Unit tests for HostAllowList::usesHttpScheme.
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Service;

use OCA\LaunchPad\Service\HostAllowList;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HostAllowListSchemeTest extends TestCase {
	/**
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function urls(): array {
		return [
			'https' => ['https://example.com/x', true],
			'http in capitals' => ['HTTP://example.com', true],
			'ftp' => ['ftp://example.com', false],
			'javascript' => ['javascript:alert(1)', false],
			'no scheme' => ['example.com', false],
			'empty' => ['', false],
		];
	}

	#[DataProvider('urls')]
	public function testUsesHttpSchemeFollowsTheScheme(string $url, bool $expected): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->never())->method('getValueString');
		$list = new HostAllowList(appConfig: $appConfig, configKey: 'k');

		$this->assertSame($expected, $list->usesHttpScheme(url: $url));
		$this->assertSame($expected, HostAllowList::hasHttpScheme(url: $url));
	}
}
