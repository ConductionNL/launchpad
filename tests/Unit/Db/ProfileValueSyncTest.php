<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Db
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 */

declare(strict_types=1);

namespace Unit\Db;

use OCA\LaunchPad\Db\ProfileFieldValues;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Unit\Support\InMemoryProfileValues;

/**
 * A sync rewrites a field only when its stored values, source or scope differ.
 *
 * @spec openspec/specs/people-widget/spec.md
 */
class ProfileValueSyncTest extends TestCase {

	/**
	 * Sync one field from the stored state and say whether it was rewritten.
	 *
	 * @param InMemoryProfileValues $values The store.
	 * @param ProfileFieldValues    $field  The field.
	 *
	 * @return bool
	 */
	private static function sync(InMemoryProfileValues $values, ProfileFieldValues $field): bool {
		$stored = $values->findGroupedByField(userId: 'pieter');

		return $values->syncValues(userId: 'pieter', field: $field, stored: ($stored[$field->fieldKey] ?? []));
	}//end sync()

	/**
	 * The first sync writes; the same values again write nothing.
	 *
	 * @return void
	 */
	public function testTheSameValuesAreNotRewritten(): void {
		$values = new InMemoryProfileValues();
		$field = new ProfileFieldValues(fieldKey: 'nc:biography', values: ['Subsidies'], source: 'nextcloud', scope: 'v2-federated');

		$this->assertTrue(condition: self::sync(values: $values, field: $field));
		$this->assertFalse(condition: self::sync(values: $values, field: $field));
		$this->assertSame(expected: 1, actual: $values->replaced);
		$this->assertCount(expectedCount: 1, haystack: $values->rows);
	}//end testTheSameValuesAreNotRewritten()

	/**
	 * An empty field with nothing stored writes nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyFieldWithNothingStoredWritesNothing(): void {
		$values = new InMemoryProfileValues();

		$this->assertFalse(condition: self::sync(values: $values, field: new ProfileFieldValues(fieldKey: 'nc:role', values: [], source: 'nextcloud')));
		$this->assertSame(expected: 0, actual: $values->replaced);
	}//end testAnEmptyFieldWithNothingStoredWritesNothing()

	/**
	 * A changed value, order, source, scope or count rewrites the field.
	 *
	 * @return array<string, array{0: ProfileFieldValues}>
	 */
	public static function changes(): array {
		return [
			'value' => [new ProfileFieldValues(fieldKey: 'f', values: ['a', 'c'], source: 'ldap', scope: null)],
			'order' => [new ProfileFieldValues(fieldKey: 'f', values: ['b', 'a'], source: 'ldap', scope: null)],
			'source' => [new ProfileFieldValues(fieldKey: 'f', values: ['a', 'b'], source: 'self', scope: null)],
			'scope' => [new ProfileFieldValues(fieldKey: 'f', values: ['a', 'b'], source: 'ldap', scope: 'v2-private')],
			'fewer' => [new ProfileFieldValues(fieldKey: 'f', values: ['a'], source: 'ldap', scope: null)],
			'cleared' => [new ProfileFieldValues(fieldKey: 'f', values: [], source: 'ldap', scope: null)],
		];
	}//end changes()

	/**
	 * A changed value, order, source, scope or count rewrites the field.
	 *
	 * @param ProfileFieldValues $changed The field as it should now be.
	 *
	 * @return void
	 */
	#[DataProvider('changes')]
	public function testAChangeRewritesTheField(ProfileFieldValues $changed): void {
		$values = new InMemoryProfileValues();
		self::sync(values: $values, field: new ProfileFieldValues(fieldKey: 'f', values: ['a', 'b'], source: 'ldap', scope: null));

		$this->assertTrue(condition: self::sync(values: $values, field: $changed));
		$this->assertSame(
			expected: $changed->values,
			actual: array_map(static fn ($row): string => $row->getValue(), $values->findGroupedByField(userId: 'pieter')['f'] ?? [])
		);
	}//end testAChangeRewritesTheField()

	/**
	 * Another person's or another field's rows do not count as stored.
	 *
	 * @return void
	 */
	public function testOnlyThePersonsOwnFieldCounts(): void {
		$values = new InMemoryProfileValues();
		$values->replaceValues(userId: 'sanne', field: new ProfileFieldValues(fieldKey: 'f', values: ['a'], source: 'ldap'));
		$values->replaceValues(userId: 'pieter', field: new ProfileFieldValues(fieldKey: 'g', values: ['a'], source: 'ldap'));

		$this->assertTrue(condition: self::sync(values: $values, field: new ProfileFieldValues(fieldKey: 'f', values: ['a'], source: 'ldap')));
	}//end testOnlyThePersonsOwnFieldCounts()
}//end class
