<?php

/**
 * QuicklinksContentValidator Test
 *
 * The `quicklinks` widget content checks on save: http(s) addresses and
 * relative Nextcloud paths pass; scripted and data URLs, protocol-relative
 * addresses, empty URLs and URLs over 2048 characters are refused.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/quicklinks-widget/spec.md#requirement-req-qlnk-008-url-sanitisation-on-save
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Service\QuicklinksContentValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for {@see QuicklinksContentValidator}.
 */
class QuicklinksContentValidatorTest extends TestCase {

	/**
	 * Content with one link to the given URL.
	 *
	 * @param mixed $url The link URL.
	 *
	 * @return array The content.
	 */
	private static function withUrl(mixed $url): array {
		return ['links' => [['label' => 'Docs', 'url' => $url, 'icon' => '']]];
	}

	/**
	 * URLs the widget saves.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function allowedUrls(): array {
		return [
			'https with a query' => ['https://example.com/page?param=value'],
			'http'               => ['http://intranet.example'],
			'relative Nextcloud' => ['/apps/files/'],
			'upper case scheme'  => ['HTTPS://Example.com'],
			'padded with spaces' => ['  https://example.com  '],
			'exactly 2048 chars' => ['https://example.com/' . str_repeat('a', (2048 - 20))],
		];
	}

	/**
	 * URLs the widget refuses.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function refusedUrls(): array {
		return [
			'javascript'        => ['javascript:void(0)'],
			'javascript alert'  => ['javascript:alert("xss")'],
			'data'              => ['data:text/html,<img src=x onerror=alert(1)>'],
			'vbscript'          => ['vbscript:msgbox(1)'],
			'protocol-relative' => ['//evil.example/'],
			'empty'             => [''],
			'only spaces'       => ['   '],
			'backslash host'    => ['/\\evil.example'],
			'scheme no host'    => ['https://'],
			'scheme then space' => ['https:// example.com'],
			'bare host'         => ['example.com'],
			'a number'          => [42],
			'one over the limit' => ['https://example.com/' . str_repeat('a', (2048 - 19))],
			'null'              => [null],
			'too long'          => ['https://example.com/' . str_repeat('a', 2048)],
		];
	}

	/**
	 * An allowed URL passes.
	 *
	 * @param string $url The URL.
	 *
	 * @return void
	 */
	#[DataProvider('allowedUrls')]
	public function testAnAllowedUrlPasses(string $url): void {
		(new QuicklinksContentValidator())->validate(content: self::withUrl(url: $url));
		$this->addToAssertionCount(count: 1);
	}//end testAnAllowedUrlPasses()

	/**
	 * A refused URL throws "Invalid URL".
	 *
	 * @param mixed $url The URL.
	 *
	 * @return void
	 */
	#[DataProvider('refusedUrls')]
	public function testARefusedUrlIsInvalid(mixed $url): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Invalid URL');
		(new QuicklinksContentValidator())->validate(content: self::withUrl(url: $url));
	}//end testARefusedUrlIsInvalid()

	/**
	 * Content without links passes; links that are not a list are refused.
	 *
	 * @return void
	 */
	public function testTheLinksShape(): void {
		(new QuicklinksContentValidator())->validate(content: []);
		$this->expectException(exception: InvalidArgumentException::class);
		(new QuicklinksContentValidator())->validate(content: ['links' => 'nope']);
	}//end testTheLinksShape()

	/**
	 * A link that is not an object, or has no url, refuses the content, even beside valid links.
	 *
	 * @return void
	 */
	public function testALinkWithoutAnAddressRefusesTheContent(): void {
		$validator = new QuicklinksContentValidator();
		$good      = ['url' => 'https://example.com'];

		foreach (['https://example.com', ['label' => 'No address']] as $bad) {
			try {
				$validator->validate(content: ['links' => [$good, $bad]]);
				$this->fail(message: 'A link without a url must be refused.');
			} catch (InvalidArgumentException $error) {
				$this->assertSame(expected: 'Invalid URL', actual: $error->getMessage());
			}
		}
	}//end testALinkWithoutAnAddressRefusesTheContent()

	/**
	 * A list of valid links of both kinds passes.
	 *
	 * @return void
	 */
	public function testAListOfValidLinksPasses(): void {
		(new QuicklinksContentValidator())->validate(
			content: ['links' => [['url' => 'https://example.com'], ['url' => '/apps/files']]]
		);
		(new QuicklinksContentValidator())->validate(content: ['links' => []]);
		$this->addToAssertionCount(count: 1);
	}//end testAListOfValidLinksPasses()
}//end class
