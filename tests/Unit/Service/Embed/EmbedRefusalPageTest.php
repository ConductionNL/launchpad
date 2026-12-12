<?php

/**
 * The page a refused embed shows in its iframe.
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Service\Embed
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Service\Embed;

use OCA\LaunchPad\Exception\EmbedRefusalException;
use OCA\LaunchPad\Service\Embed\EmbedRefusalPage;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Which requests get the page, and what the page answers.
 */
#[CoversClass(EmbedRefusalPage::class)]
#[UsesClass(EmbedRefusalException::class)]
final class EmbedRefusalPageTest extends TestCase {

	/**
	 * Fetch metadata decides when the browser sends it; otherwise an Accept that asks for HTML first.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public static function requests(): array {
		return [
			'iframe'                         => ['iframe', '', true],
			'frame, upper case and spaced'   => [' FRAME ', '', true],
			'document'                       => ['document', 'application/json', true],
			'fetch from script'              => ['empty', 'text/html', false],
			'image'                          => ['image', '', false],
			'no metadata, HTML first'        => ['', ' Text/HTML,application/xhtml+xml', true],
			'no metadata, JSON first'        => ['', 'application/json, text/html', false],
			'no metadata, no Accept'         => ['', '', false],
		];
	}//end requests()

	/**
	 * Whether the request is a browser loading the route as a page.
	 *
	 * @param string $destination The Sec-Fetch-Dest header.
	 * @param string $accept      The Accept header.
	 * @param bool   $wanted      Whether the page is wanted.
	 *
	 * @return void
	 */
	#[DataProvider('requests')]
	public function testThePageIsWantedByABrowserLoadingAFrameOrPage(string $destination, string $accept, bool $wanted): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnMap([['Sec-Fetch-Dest', $destination], ['Accept', $accept]]);

		$this->assertSame($wanted, (new EmbedRefusalPage())->wanted($request));
	}//end testThePageIsWantedByABrowserLoadingAFrameOrPage()

	/**
	 * The page carries the refusal's status, headers, code and message, may be framed anywhere, and is not cached.
	 *
	 * @return void
	 */
	public function testThePageCarriesTheRefusalAndMayBeFramedAnywhere(): void {
		$refusal = new EmbedRefusalException(
			403,
			['error' => 'origin_not_allowed', 'message' => 'This origin may not embed the dashboard.'],
			['X-Embed-Refusal' => 'origin_not_allowed']
		);

		$response = (new EmbedRefusalPage())->response($refusal);

		$this->assertSame(403, $response->getStatus());
		$this->assertSame('embed-refused', $response->getTemplateName());
		$this->assertSame('base', $response->getRenderAs());
		$this->assertSame(
			['error' => 'origin_not_allowed', 'message' => 'This origin may not embed the dashboard.'],
			$response->getParams()
		);
		$headers = (new ReflectionProperty(Response::class, 'headers'))->getValue($response);
		$this->assertSame('origin_not_allowed', $headers['X-Embed-Refusal']);
		$this->assertSame('nosniff', $headers['X-Content-Type-Options']);
		$this->assertSame('strict-origin', $headers['Referrer-Policy']);
		$this->assertSame('no-store', $headers['Cache-Control']);
		$this->assertStringContainsString('frame-ancestors \'self\' *', $response->getContentSecurityPolicy()->buildPolicy());
	}//end testThePageCarriesTheRefusalAndMayBeFramedAnywhere()

	/**
	 * A refusal body without a code or message answers the generic ones.
	 *
	 * @return void
	 */
	public function testABareRefusalAnswersTheGenericCodeAndMessage(): void {
		$response = (new EmbedRefusalPage())->response(new EmbedRefusalException(401, []));

		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['error' => 'refused', 'message' => 'The embed was refused.'], $response->getParams());
	}//end testABareRefusalAnswersTheGenericCodeAndMessage()
}//end class
