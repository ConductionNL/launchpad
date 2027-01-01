<?php

/**
 * The title a placement shows: the first non-blank candidate, else the widget id.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-acknowledgements/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\PlacementTitle;
use PHPUnit\Framework\TestCase;

class PlacementTitleTest extends TestCase {

	private function placement(?string $customTitle, ?string $prompt): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setWidgetId('notice');
		$placement->setCustomTitle($customTitle);
		$placement->setAcknowledgementPrompt($prompt);

		return $placement;
	}

	public function testTheCustomTitleWinsAndIsTrimmed(): void {
		$this->assertSame('Fire drill', (new PlacementTitle())->titleOf($this->placement('  Fire drill ', 'Read this')));
	}

	public function testABlankCustomTitleFallsThroughToThePrompt(): void {
		$this->assertSame('Read this', (new PlacementTitle())->titleOf($this->placement('   ', 'Read this')));
	}

	public function testWithNoTitleAtAllItIsTheWidgetId(): void {
		$this->assertSame('notice', (new PlacementTitle())->titleOf($this->placement(null, '')));
	}
}
