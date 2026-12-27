<?php

/**
 * Unit tests for FramingHeaders.
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Service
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

namespace OCA\LaunchPad\Tests\Unit\Service;

use OCA\LaunchPad\Service\FramingHeaders;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;

/**
 * A site's response refuses our frame through X-Frame-Options or frame-ancestors.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
class FramingHeadersTest extends TestCase {

	/**
	 * A response carrying the given headers.
	 *
	 * @param array<string, string> $headers The header values by name.
	 *
	 * @return IResponse
	 */
	private function response(array $headers): IResponse {
		$response = $this->createStub(IResponse::class);
		$response->method('getHeader')->willReturnCallback(
			static fn (string $name): string => ($headers[$name] ?? '')
		);

		return $response;
	}//end response()

	/**
	 * Any X-Frame-Options value that refuses framing is reported, in any case.
	 *
	 * @return void
	 */
	public function testXFrameOptionsRefuses(): void {
		$framing = new FramingHeaders();

		self::assertSame('x_frame_options', $framing->refusal($this->response(['X-Frame-Options' => 'DENY'])));
		self::assertSame('x_frame_options', $framing->refusal($this->response(['X-Frame-Options' => ' SameOrigin '])));
		self::assertSame('x_frame_options', $framing->refusal($this->response(['X-Frame-Options' => 'ALLOW-FROM https://a.example'])));
	}//end testXFrameOptionsRefuses()

	/**
	 * An unrelated X-Frame-Options value does not refuse.
	 *
	 * @return void
	 */
	public function testAnUnknownXFrameOptionsValueDoesNotRefuse(): void {
		self::assertNull((new FramingHeaders())->refusal($this->response(['X-Frame-Options' => 'allowall'])));
	}//end testAnUnknownXFrameOptionsValueDoesNotRefuse()

	/**
	 * Frame-ancestors none, self and a bare keyword refuse; a wildcard or a host URL does not.
	 *
	 * @return void
	 */
	public function testFrameAncestorsDirectives(): void {
		$framing = new FramingHeaders();
		$csp     = static fn (string $value): array => ['Content-Security-Policy' => $value];

		self::assertSame('frame_ancestors', $framing->refusal($this->response($csp("frame-ancestors 'none'"))));
		self::assertSame('frame_ancestors', $framing->refusal($this->response($csp("default-src 'self'; frame-ancestors 'self'; img-src *"))));
		self::assertNull($framing->refusal($this->response($csp('frame-ancestors *'))));
		self::assertNull($framing->refusal($this->response($csp('frame-ancestors https://launchpad.example'))));
	}//end testFrameAncestorsDirectives()

	/**
	 * Without framing headers, or without a frame-ancestors directive, the frame is allowed.
	 *
	 * @return void
	 */
	public function testNoHeadersAllowsFraming(): void {
		$framing = new FramingHeaders();

		self::assertNull($framing->refusal($this->response([])));
		self::assertNull($framing->refusal($this->response(['Content-Security-Policy' => "default-src 'self'"])));
	}//end testNoHeadersAllowsFraming()

	/**
	 * X-Frame-Options is checked before the policy.
	 *
	 * @return void
	 */
	public function testXFrameOptionsComesFirst(): void {
		$both = $this->response(['X-Frame-Options' => 'DENY', 'Content-Security-Policy' => "frame-ancestors 'none'"]);

		self::assertSame('x_frame_options', (new FramingHeaders())->refusal($both));
	}//end testXFrameOptionsComesFirst()
}//end class
