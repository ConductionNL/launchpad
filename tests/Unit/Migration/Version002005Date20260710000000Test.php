<?php

/**
 * Unit tests for the role tables rename migration.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Migration
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use OCA\LaunchPad\Migration\Version002005Date20260710000000;
use OCP\DB\ISchemaWrapper;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Version002005Date20260710000000.
 *
 * @spec openspec/specs/role-feature-permissions/spec.md
 */
class Version002005Date20260710000000Test extends TestCase {

	/**
	 * Run the pre-schema step over a database holding the given tables.
	 *
	 * @param list<string> $tables     Tables that exist, unprefixed.
	 * @param string       $prefix     The configured table prefix.
	 * @param list<string> $statements  Receives the SQL that was executed.
	 * @param list<string> $messages    Receives the output messages.
	 *
	 * @return void
	 */
	private function runStep(array $tables, string $prefix, array &$statements, array &$messages): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('executeStatement')->willReturnCallback(
			function (string $sql) use (&$statements): int {
				$statements[] = $sql;
				return 0;
			}
		);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->with('dbtableprefix', 'oc_')->willReturn($prefix);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $tableName): bool => in_array($tableName, $tables, true));

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		(new Version002005Date20260710000000($connection, $config))->preSchemaChange($output, static fn () => $schema, []);
	}

	/**
	 * Both legacy tables are renamed to the abbreviated names, under the configured prefix.
	 *
	 * @return void
	 */
	public function testLegacyTablesAreRenamedUnderThePrefix(): void {
		$statements = [];
		$messages = [];
		$this->runStep(['launchpad_role_feature_perms', 'launchpad_role_layout_defaults'], 'x_', $statements, $messages);

		$this->assertSame(
			[
				'ALTER TABLE x_launchpad_role_feature_perms RENAME TO x_launchpad_role_feat_perms',
				'ALTER TABLE x_launchpad_role_layout_defaults RENAME TO x_launchpad_role_layout_def',
			],
			$statements
		);
		$this->assertCount(2, $messages);
	}

	/**
	 * A table whose abbreviated target exists, or whose legacy table never existed, is left alone.
	 *
	 * @return void
	 */
	public function testMigratedAndMissingTablesAreSkipped(): void {
		$statements = [];
		$messages = [];
		$this->runStep(
			['launchpad_role_feature_perms', 'launchpad_role_feat_perms'],
			'oc_',
			$statements,
			$messages
		);

		$this->assertSame([], $statements);
		$this->assertSame([], $messages);
	}

	/**
	 * Only the legacy table that exists is renamed.
	 *
	 * @return void
	 */
	public function testOnlyTheExistingLegacyTableIsRenamed(): void {
		$statements = [];
		$messages = [];
		$this->runStep(['launchpad_role_layout_defaults'], 'oc_', $statements, $messages);

		$this->assertSame(
			['ALTER TABLE oc_launchpad_role_layout_defaults RENAME TO oc_launchpad_role_layout_def'],
			$statements
		);
	}

	/**
	 * The step has no declarative schema change.
	 *
	 * @return void
	 */
	public function testThereIsNoDeclarativeSchemaChange(): void {
		$step = new Version002005Date20260710000000(
			$this->createMock(IDBConnection::class),
			$this->createMock(IConfig::class)
		);

		$this->assertNull($step->changeSchema($this->createMock(IOutput::class), static fn () => null, []));
	}
}
