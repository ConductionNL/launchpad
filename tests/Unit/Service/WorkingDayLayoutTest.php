<?php

/**
 * WorkingDayLayoutTest
 *
 * Unit tests for how the start page's working-day row is laid out.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\WorkingDayLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The values WorkingDayLayout carries are the ones it was given.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md
 */
#[CoversClass(WorkingDayLayout::class)]
final class WorkingDayLayoutTest extends TestCase {

	/**
	 * The heading, the leading seeds, the width and the column read back as given.
	 *
	 * @return void
	 */
	public function testItKeepsTheHeadingLeadWidthAndColumn(): void {
		$lead   = [['widgetId' => 'nc-widget']];
		$layout = new WorkingDayLayout(heading: 'Mail, calendar and where you left off', lead: $lead, width: 4, column: 4);

		self::assertSame(expected: 'Mail, calendar and where you left off', actual: $layout->heading);
		self::assertSame(expected: $lead, actual: $layout->lead);
		self::assertSame(expected: 4, actual: $layout->width);
		self::assertSame(expected: 4, actual: $layout->column);
	}//end testItKeepsTheHeadingLeadWidthAndColumn()
}//end class
