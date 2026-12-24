<?php

/**
 * SeedRolePermissions golden test
 *
 * Pins the rows the role seed repair step inserts and the lines it writes,
 * on a fresh install and when rows exist, against a recorded fixture.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Repair
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Repair;

use OCA\LaunchPad\Db\RoleFeaturePermission;
use OCA\LaunchPad\Db\RoleFeaturePermissionMapper;
use OCA\LaunchPad\Db\RoleLayoutDefault;
use OCA\LaunchPad\Db\RoleLayoutDefaultMapper;
use OCA\LaunchPad\Repair\SeedRolePermissions;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The seeded rows, case by case.
 */
#[CoversClass(\OCA\LaunchPad\Repair\SeedRolePermissions::class)]
#[UsesClass(\OCA\LaunchPad\Db\RoleFeaturePermission::class)]
#[UsesClass(\OCA\LaunchPad\Db\RoleLayoutDefault::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTypeList::class)]
class SeedRolePermissionsGoldenTest extends TestCase {

	private const FIXTURE = __DIR__ . '/fixtures/seed-role-permissions.json';

	/**
	 * Both cases match the recorded fixture.
	 *
	 * @return void
	 */
	public function testSeedMatchesTheRecordedFixture(): void {
		$actual = [
			'fresh' => $this->seed(existing: []),
			'already seeded' => $this->seed(existing: [new RoleFeaturePermission()]),
		];

		if (getenv('LAUNCHPAD_RECORD_GOLDEN') === '1') {
			file_put_contents(self::FIXTURE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
			$this->markTestIncomplete(message: 'Fixture recorded.');
		}

		$this->assertSame(expected: json_decode((string)file_get_contents(self::FIXTURE), true), actual: $actual);
	}

	/**
	 * Rules gone but layout defaults kept: the rules are seeded again and an
	 * existing layout default is not inserted a second time (its group and
	 * widget are unique), the others are.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-011-the-shipped-default-rule-lets-every-user-add-launchpads-own-widgets
	 */
	public function testAnExistingLayoutDefaultIsNotInsertedAgain(): void {
		$fresh = $this->seed(existing: []);
		$kept = $this->seed(existing: [], existingDefaults: ['medewerkers/activity']);

		$defaultInserts = static fn (array $log): array => array_values(array_filter(
			$log,
			static fn (string $line): bool => str_starts_with($line, 'insert ' . RoleLayoutDefault::class)
		));
		$this->assertCount(expectedCount: count($defaultInserts($fresh)) - 1, haystack: $defaultInserts($kept));
		foreach ($defaultInserts($kept) as $line) {
			$this->assertFalse(condition: str_contains($line, '"groupId":"medewerkers","widgetId":"activity"'));
		}
		$this->assertContains(needle: 'output RoleLayoutDefault already present: medewerkers/activity', haystack: $kept);
		$this->assertSame(
			expected: array_values(array_filter($fresh, static fn (string $l): bool => str_starts_with($l, 'insert ' . RoleFeaturePermission::class))),
			actual: array_values(array_filter($kept, static fn (string $l): bool => str_starts_with($l, 'insert ' . RoleFeaturePermission::class)))
		);
	}

	/**
	 * Run the step and record the inserted rows and written lines.
	 *
	 * @param array<int, RoleFeaturePermission> $existing         Rows already present.
	 * @param array<int, string>                $existingDefaults Layout defaults already present, as "group/widget".
	 *
	 * @return array<int, mixed>
	 */
	private function seed(array $existing, array $existingDefaults = []): array {
		$log = [];
		$insert = static function (Entity $entity) use (&$log): Entity {
			$row = $entity->jsonSerialize();
			$log[] = 'insert ' . get_class($entity) . ' ' . json_encode(array_diff_key($row, ['createdAt' => 1, 'updatedAt' => 1]))
				. ' stamped ' . json_encode($row['createdAt'] !== null && $row['createdAt'] === $row['updatedAt']);
			return $entity;
		};
		$perms = $this->getMockBuilder(className: RoleFeaturePermissionMapper::class)->disableOriginalConstructor()->getMock();
		$perms->method('findAll')->willReturn($existing);
		$perms->method('insert')->willReturnCallback($insert);
		$defaults = $this->getMockBuilder(className: RoleLayoutDefaultMapper::class)->disableOriginalConstructor()->getMock();
		$defaults->method('insert')->willReturnCallback($insert);
		$defaults->method('findByGroupAndWidget')->willReturnCallback(
			static function (string $groupId, string $widgetId) use ($existingDefaults): RoleLayoutDefault {
				if (in_array($groupId . '/' . $widgetId, $existingDefaults, true) === false) {
					throw new DoesNotExistException('none');
				}

				return new RoleLayoutDefault();
			}
		);
		$output = $this->getMockBuilder(className: IOutput::class)->getMock();
		$output->method('info')->willReturnCallback(static function (string $message) use (&$log): void {
			$log[] = 'output ' . $message;
		});
		$logger = $this->getMockBuilder(className: LoggerInterface::class)->getMock();
		foreach (['debug', 'info'] as $level) {
			$logger->method($level)->willReturnCallback(static function (string $message) use ($level, &$log): void {
				$log[] = 'log ' . $level . ' ' . $message;
			});
		}

		(new SeedRolePermissions(permMapper: $perms, defMapper: $defaults, logger: $logger))->run(output: $output);

		return $log;
	}
}
