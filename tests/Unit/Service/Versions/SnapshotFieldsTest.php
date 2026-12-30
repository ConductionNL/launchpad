<?php

/**
 * SnapshotFields unit tests (dashboard versioning, REQ-VERSUI-004).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service\Versions
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Service\Versions;

use OCA\LaunchPad\Service\Versions\SnapshotFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The defensive reads of a dashboard snapshot.
 *
 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-each-automatic-version-says-what-changed-req-versui-004
 */
#[CoversClass(SnapshotFields::class)]
class SnapshotFieldsTest extends TestCase {

	public function testAWidgetIsNamedByItsCustomTitleThenItsContentTitleThenItsWidgetId(): void {
		$fields = new SnapshotFields();

		$this->assertSame('Mine', $fields->widgetName(placement: ['customTitle' => ' Mine ', 'content' => ['title' => 'Inner'], 'widgetId' => 'w']));
		$this->assertSame('Inner', $fields->widgetName(placement: ['customTitle' => '  ', 'content' => ['title' => 'Inner'], 'widgetId' => 'w']));
		$this->assertSame('w', $fields->widgetName(placement: ['content' => ['title' => ''], 'widgetId' => 'w']));
		$this->assertSame('w', $fields->widgetName(placement: ['content' => 'not-an-array', 'widgetId' => 'w']));
		$this->assertSame('', $fields->widgetName(placement: []));
	}

	public function testPlacementsAreKeyedByUuidOrIdAndThoseWithoutOneAreSkipped(): void {
		$snapshot = ['placements' => [
			['uuid' => 'u1', 'id' => 5, 'n' => 1],
			['id' => 7, 'n' => 2],
			['n' => 3],
			'not-a-placement',
			['uuid' => ['bad'], 'n' => 4],
		]];

		$this->assertSame(
			['u1' => ['uuid' => 'u1', 'id' => 5, 'n' => 1], '7' => ['id' => 7, 'n' => 2]],
			(new SnapshotFields())->placementsById(snapshot: $snapshot)
		);
	}

	public function testPlacementsOfAnotherShapeGiveNothing(): void {
		$fields = new SnapshotFields();

		$this->assertSame([], $fields->placementsById(snapshot: []));
		$this->assertSame([], $fields->placementsById(snapshot: ['placements' => 'x']));
	}

	public function testASectionIsReturnedOnlyWhenItIsAnArray(): void {
		$fields = new SnapshotFields();

		$this->assertSame(['a' => 1], $fields->section(snapshot: ['meta' => ['a' => 1]], key: 'meta'));
		$this->assertSame([], $fields->section(snapshot: ['meta' => 'text'], key: 'meta'));
		$this->assertSame([], $fields->section(snapshot: [], key: 'meta'));
	}

	public function testDecodeReturnsAnArrayOrNullForAnythingThatIsNotAnObject(): void {
		$fields = new SnapshotFields();

		$this->assertSame(['a' => 1], $fields->decode(json: '{"a":1}'));
		$this->assertNull($fields->decode(json: '"text"'));
		$this->assertNull($fields->decode(json: '12'));
		$this->assertNull($fields->decode(json: 'not json'));
	}

	public function testTextTrimsAScalarAndEmptiesEverythingElse(): void {
		$fields = new SnapshotFields();

		$this->assertSame('a b', $fields->text(value: '  a b '));
		$this->assertSame('12', $fields->text(value: 12));
		$this->assertSame('1', $fields->text(value: true));
		$this->assertSame('', $fields->text(value: null));
		$this->assertSame('', $fields->text(value: ['x']));
	}
}
