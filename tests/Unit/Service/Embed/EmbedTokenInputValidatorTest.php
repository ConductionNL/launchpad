<?php

/**
 * EmbedTokenInputValidator unit tests (REQ-EMB-001).
 *
 * @category  Test
 * @package   Unit\Service\Embed
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md
 */

declare(strict_types=1);

namespace Unit\Service\Embed;

use OCA\LaunchPad\Service\Embed\CspService;
use OCA\LaunchPad\Service\Embed\EmbedTokenInputValidator;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The create payload of an embed token is refused field by field.
 */
#[CoversClass(EmbedTokenInputValidator::class)]
#[UsesClass(\OCA\LaunchPad\Service\Embed\CspService::class)]
#[UsesClass(\OCA\LaunchPad\Service\Embed\HostOriginRefusal::class)]
class EmbedTokenInputValidatorTest extends TestCase {

	private const NOW = 1779460200;

	/**
	 * A payload that every check accepts.
	 *
	 * @return array<string, mixed>
	 */
	private function valid(): array {
		return [
			'name'            => 'Gemeente Zeist WOO',
			'subject'         => ['type' => 'widget', 'id' => 'woo-widget-uuid'],
			'scope'           => ['mode' => 'read', 'allowedActions' => []],
			'hostOrigins'     => ['https://intranet.zeist.nl'],
			'rateLimitPolicy' => ['requestsPerMinute' => 600, 'burstSize' => 60],
		];
	}//end valid()

	/**
	 * The validator under test, on a fixed clock.
	 *
	 * @return EmbedTokenInputValidator
	 */
	private function validator(): EmbedTokenInputValidator {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);

		return new EmbedTokenInputValidator(new CspService(), $time);
	}//end validator()

	/**
	 * A complete payload is accepted.
	 *
	 * @return void
	 */
	public function testAValidPayloadIsAccepted(): void {
		$this->assertNull($this->validator()->refusalFor($this->valid()));
	}//end testAValidPayloadIsAccepted()

	/**
	 * Each broken field is refused with its own error code and field.
	 *
	 * @return void
	 */
	public function testEachBrokenFieldIsRefusedWithItsErrorCode(): void {
		$cases = [
			'invalid_name'            => ['name' => '  '],
			'invalid_subject'         => ['subject' => ['type' => 'page', 'id' => 'x']],
			'invalid_scope'           => ['scope' => ['mode' => 'write']],
			'invalid_rateLimitPolicy' => ['rateLimitPolicy' => ['requestsPerMinute' => 0, 'burstSize' => 5]],
			'invalid_tokenExpiresAt'  => ['tokenExpiresAt' => gmdate('c', self::NOW - 60)],
		];

		foreach ($cases as $error => $change) {
			$refusal = $this->validator()->refusalFor(array_replace($this->valid(), $change));
			$this->assertSame($error, $refusal['error'] ?? null, $error);
			$this->assertSame('error', $refusal['status']);
		}
	}//end testEachBrokenFieldIsRefusedWithItsErrorCode()

	/**
	 * An unknown allowed action is refused on scope.allowedActions.
	 *
	 * @return void
	 */
	public function testAnUnknownAllowedActionIsRefused(): void {
		$input = $this->valid();
		$input['scope']['allowedActions'] = ['launch-missiles'];

		$refusal = $this->validator()->refusalFor($input);

		$this->assertSame(['scope.allowedActions' => 'invalid_scope'], $refusal['fieldErrors']);
	}//end testAnUnknownAllowedActionIsRefused()

	/**
	 * A wildcard host origin is refused before the rate limit and expiry are looked at.
	 *
	 * @return void
	 */
	public function testAWildcardHostOriginIsRefused(): void {
		$input                = $this->valid();
		$input['hostOrigins'] = ['*'];

		$this->assertSame('error', $this->validator()->refusalFor($input)['status']);
	}//end testAWildcardHostOriginIsRefused()

	/**
	 * A future expiry and no policy are both acceptable.
	 *
	 * @return void
	 */
	public function testAFutureExpiryAndNoPolicyAreAccepted(): void {
		$input                   = $this->valid();
		$input['rateLimitPolicy'] = null;
		$input['tokenExpiresAt']  = gmdate('c', self::NOW + 3600);

		$this->assertNull($this->validator()->refusalFor($input));
	}//end testAFutureExpiryAndNoPolicyAreAccepted()

	/**
	 * The refusal shape names the field and its error.
	 *
	 * @return void
	 */
	public function testTheRefusalShapeNamesTheField(): void {
		$this->assertSame(
			['status' => 'error', 'error' => 'e', 'message' => 'm', 'fieldErrors' => ['f' => 'e']],
			EmbedTokenInputValidator::refusal(error: 'e', message: 'm', field: 'f')
		);
	}//end testTheRefusalShapeNamesTheField()
}//end class
