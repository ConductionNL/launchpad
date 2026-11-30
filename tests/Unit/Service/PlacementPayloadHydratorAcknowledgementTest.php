<?php

/**
 * PlacementPayloadHydratorAcknowledgementTest
 *
 * The shipped demo data (seed and showcases) may carry a mandatory read; an
 * import does not, because hydrate() leaves the acknowledgement fields out.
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
 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-003-install-showcase-endpoint
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\PlacementPayloadHydrator;
use PHPUnit\Framework\TestCase;

class PlacementPayloadHydratorAcknowledgementTest extends TestCase {

	private const PAYLOAD = [
		'widgetId' => 'text',
		'requiresAcknowledgement' => 1,
		'acknowledgementPrompt' => 'Ik heb dit gelezen',
		'acknowledgementDeadline' => '+5 days',
	];

	/**
	 * Hydrating alone drops the read receipt.
	 *
	 * @return void
	 */
	public function testHydrateLeavesTheReadReceiptOut(): void {
		$placement = (new PlacementPayloadHydrator())->hydrate(dashboardId: 5, payload: self::PAYLOAD);

		$this->assertSame(expected: 0, actual: $placement->getRequiresAcknowledgement());
	}//end testHydrateLeavesTheReadReceiptOut()

	/**
	 * The receipt, its prompt and a deadline resolved from the run time.
	 *
	 * @return void
	 */
	public function testApplyAcknowledgementCarriesTheReadReceipt(): void {
		$hydrator = new PlacementPayloadHydrator();
		$placement = $hydrator->applyAcknowledgement(
			placement: $hydrator->hydrate(dashboardId: 5, payload: self::PAYLOAD),
			payload: self::PAYLOAD
		);

		$this->assertSame(expected: 1, actual: $placement->getRequiresAcknowledgement());
		$this->assertSame(expected: 'Ik heb dit gelezen', actual: $placement->getAcknowledgementPrompt());
		$this->assertSame(
			expected: (new \DateTime('+5 days'))->format(format: 'Y-m-d'),
			actual: substr(string: (string)$placement->getAcknowledgementDeadline(), offset: 0, length: 10)
		);
	}//end testApplyAcknowledgementCarriesTheReadReceipt()

	/**
	 * A prompt with a value per language keeps every language
	 * (widget-texts-per-language REQ-WTL-001).
	 *
	 * @return void
	 */
	public function testAPromptPerLanguageKeepsEveryLanguage(): void {
		$payload   = ['acknowledgementPrompt' => ['nl' => 'Ik heb dit gelezen', 'en' => 'I have read this']] + self::PAYLOAD;
		$hydrator  = new PlacementPayloadHydrator();
		$placement = $hydrator->applyAcknowledgement(placement: $hydrator->hydrate(dashboardId: 5, payload: $payload), payload: $payload);

		$this->assertSame(expected: 'Ik heb dit gelezen', actual: $placement->getAcknowledgementPrompt());
		$this->assertSame(
			expected: ['nl' => 'Ik heb dit gelezen', 'en' => 'I have read this'],
			actual: $placement->getTextTranslationsArray()['acknowledgementPrompt']
		);
	}//end testAPromptPerLanguageKeepsEveryLanguage()

	/**
	 * A payload without a receipt is left as it is.
	 *
	 * @return void
	 */
	public function testNoReceiptAskedLeavesThePlacement(): void {
		$hydrator = new PlacementPayloadHydrator();
		$placement = $hydrator->applyAcknowledgement(
			placement: $hydrator->hydrate(dashboardId: 5, payload: ['widgetId' => 'text']),
			payload: ['widgetId' => 'text']
		);

		$this->assertSame(expected: 0, actual: $placement->getRequiresAcknowledgement());
	}//end testNoReceiptAskedLeavesThePlacement()
}//end class
