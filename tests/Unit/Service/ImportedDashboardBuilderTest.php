<?php

/**
 * ImportedDashboardBuilderTest
 *
 * Unit tests for the Dashboard entity an imported payload becomes.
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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\ImportedDashboardBuilder;
use OCA\LaunchPad\Service\ImportOwnership;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Who owns an imported dashboard, and that it arrives inactive.
 *
 * @spec openspec/specs/dashboard-export-import/spec.md
 */
class ImportedDashboardBuilderTest extends TestCase {

	/**
	 * Build a dashboard from a payload.
	 *
	 * @param array<string, mixed> $payload       The payload.
	 * @param bool                 $preserveUuids Whether the source identity is kept.
	 *
	 * @return Dashboard The built entity.
	 */
	private function build(array $payload, bool $preserveUuids): Dashboard {
		$builder = new ImportedDashboardBuilder(logger: $this->createMock(type: LoggerInterface::class));
		return $builder->build(payload: $payload, ownership: new ImportOwnership(currentUserId: 'importer', preserveUuids: $preserveUuids));
	}//end build()

	/**
	 * A personal dashboard belongs to the importer unless identity is preserved.
	 *
	 * @return void
	 */
	public function testAPersonalDashboardBelongsToTheImporter(): void {
		$payload = ['uuid' => 'd-1', 'name' => 'Mine', 'type' => Dashboard::TYPE_USER, 'userId' => 'source-owner'];

		self::assertSame(expected: 'importer', actual: $this->build(payload: $payload, preserveUuids: false)->getUserId());
		self::assertSame(expected: 'source-owner', actual: $this->build(payload: $payload, preserveUuids: true)->getUserId());
	}//end testAPersonalDashboardBelongsToTheImporter()

	/**
	 * An admin template belongs to nobody, and nothing arrives active or default.
	 *
	 * @return void
	 */
	public function testAnAdminTemplateBelongsToNobodyAndArrivesInactive(): void {
		$dashboard = $this->build(
			payload: ['uuid' => 't-1', 'name' => 'Template', 'type' => Dashboard::TYPE_ADMIN_TEMPLATE, 'userId' => 'admin'],
			preserveUuids: false
		);

		self::assertNull(actual: $dashboard->getUserId());
		self::assertSame(expected: Dashboard::TYPE_ADMIN_TEMPLATE, actual: $dashboard->getType());
		self::assertSame(expected: 0, actual: (int)$dashboard->getIsActive());
		self::assertSame(expected: 0, actual: (int)$dashboard->getIsDefault());
	}//end testAnAdminTemplateBelongsToNobodyAndArrivesInactive()
}//end class
