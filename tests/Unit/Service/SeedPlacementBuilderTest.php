<?php

/**
 * SeedPlacementBuilder unit tests (REQ-DEMO-003).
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
 * @spec openspec/specs/demo-data-showcases/spec.md
 */


declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\SeedPlacementBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A seed payload becomes a placement, with its read receipt when it asks for one.
 */
#[CoversClass(SeedPlacementBuilder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Service\PlacementPayloadHydrator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Service\TileModeNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
class SeedPlacementBuilderTest extends TestCase {

	/**
	 * A payload that asks for an acknowledgement gets one, with its deadline.
	 *
	 * @return void
	 */
	public function testAnAcknowledgementIsWrittenWhenAsked(): void {
		$placement = (new SeedPlacementBuilder())->placementFor(7, [
			'widgetId'                => 'text',
			'requiresAcknowledgement' => 1,
			'acknowledgementDeadline' => '2030-01-02 03:04:05',
		]);

		$this->assertSame(7, (int)$placement->getDashboardId());
		$this->assertSame(1, (int)$placement->getRequiresAcknowledgement());
		$this->assertSame('2030-01-02 03:04:05', $placement->getAcknowledgementDeadline());
	}//end testAnAcknowledgementIsWrittenWhenAsked()

	/**
	 * A payload without the request carries no read receipt.
	 *
	 * @return void
	 */
	public function testNoAcknowledgementWithoutTheRequest(): void {
		$placement = (new SeedPlacementBuilder())->placementFor(7, ['widgetId' => 'text']);

		$this->assertSame(7, (int)$placement->getDashboardId());
		$this->assertSame(0, (int)$placement->getRequiresAcknowledgement());
		$this->assertNull($placement->getAcknowledgementDeadline());
	}//end testNoAcknowledgementWithoutTheRequest()
}//end class
