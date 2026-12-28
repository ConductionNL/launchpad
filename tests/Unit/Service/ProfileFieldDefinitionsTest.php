<?php

/**
 * Unit tests for ProfileFieldDefinitions.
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
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Service\ProfileFieldDefinitions;
use OCA\LaunchPad\Service\ProfileFieldService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The rules a list of profile field definitions must meet.
 *
 * @spec openspec/specs/people-widget/spec.md
 */
class ProfileFieldDefinitionsTest extends TestCase {

	/**
	 * A definition is normalised: label trimmed, defaults filled, and the
	 * LDAP attribute of a field that is not from LDAP emptied.
	 *
	 * @return void
	 */
	public function testADefinitionIsNormalised(): void {
		$definitions = (new ProfileFieldDefinitions())->validate(
			raw: [['key' => 'subjects', 'label' => '  Vakken ', 'type' => 'tags', 'ldapAttribute' => 'ou']]
		);

		$this->assertSame(
			expected: [
				[
					'key' => 'subjects',
					'label' => 'Vakken',
					'type' => 'tags',
					'source' => 'self',
					'ldapAttribute' => '',
					'searchable' => false,
					'shownInWidget' => true,
					'visibility' => 'everyone',
					'department' => false,
					'startDate' => false,
				],
			],
			actual: $definitions
		);
	}//end testADefinitionIsNormalised()

	/**
	 * Marking a later date field as the start date unmarks the earlier one
	 * (REQ-PEX-005), and only a date field can be the start date.
	 *
	 * @return void
	 */
	public function testTheLastStartDateWins(): void {
		$definitions = (new ProfileFieldDefinitions())->validate(
			raw: [
				['key' => 'hired', 'label' => 'In dienst', 'type' => 'date', 'startDate' => true],
				['key' => 'started', 'label' => 'Gestart', 'type' => 'date', 'startDate' => true],
				['key' => 'room', 'label' => 'Kamer', 'startDate' => true],
			]
		);

		$this->assertSame(expected: [false, true, false], actual: array_column($definitions, 'startDate'));
	}//end testTheLastStartDateWins()

	/**
	 * An LDAP field keeps its attribute.
	 *
	 * @return void
	 */
	public function testAnLdapFieldKeepsItsAttribute(): void {
		$definitions = (new ProfileFieldDefinitions())->validate(
			raw: [['key' => 'room', 'label' => 'Kamer', 'source' => 'ldap', 'ldapAttribute' => 'roomNumber']]
		);

		$this->assertSame(expected: 'roomNumber', actual: $definitions[0]['ldapAttribute']);
	}//end testAnLdapFieldKeepsItsAttribute()

	/**
	 * Each broken list, with part of the reason it is refused for.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function refusals(): array {
		$field = static fn (string $key): array => ['key' => $key, 'label' => 'Veld'];
		$tooMany = array_map($field, range('a', chr(ord('a') + ProfileFieldService::MAX_FIELDS)));
		return [
			'too many fields'    => [$tooMany, 'At most '],
			'not an object'      => [['room'], 'must be an object'],
			'malformed key'      => [[['key' => 'Room', 'label' => 'Kamer']], 'lower case'],
			'empty label'        => [[['key' => 'room', 'label' => '  ']], 'label must be 1 to 64'],
			'unknown type'       => [[['key' => 'room', 'label' => 'Kamer', 'type' => 'colour']], 'Field type must be one of'],
			'unknown visibility' => [[['key' => 'room', 'label' => 'Kamer', 'visibility' => 'me']], 'Field visibility must be one of'],
			'ldap without name'  => [[['key' => 'room', 'label' => 'Kamer', 'source' => 'ldap']], 'needs an LDAP attribute'],
			'duplicate key'      => [[$field('room'), $field('room')], 'Duplicate field key'],
			'two departments'    => [
				[
					['key' => 'team', 'label' => 'Team', 'department' => true],
					['key' => 'unit', 'label' => 'Afdeling', 'department' => true],
				],
				'Only one profile field can be the department',
			],
		];
	}//end refusals()

	/**
	 * A broken list of definitions is refused.
	 *
	 * @param array  $raw     The definitions.
	 * @param string $message Part of the reason.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testABrokenListIsRefused(array $raw, string $message): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: $message);

		(new ProfileFieldDefinitions())->validate(raw: $raw);
	}//end testABrokenListIsRefused()
}//end class
