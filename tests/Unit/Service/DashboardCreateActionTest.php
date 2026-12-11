<?php

/**
 * DashboardCreateActionTest
 *
 * The create action a dashboard stores: a label (a text or a language map)
 * and a path on this Nextcloud; anything else is refused.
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
 * @spec openspec/changes/dashboard-create-action/specs/dashboard-create-action/spec.md#requirement-req-dca-001-a-dashboard-may-name-one-create-action
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Service\DashboardCreateAction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests DashboardCreateAction::validated().
 */
class DashboardCreateActionTest extends TestCase {

	/**
	 * Null and the empty array mean no create action.
	 *
	 * @return void
	 */
	public function testNothingMeansNoAction(): void {
		$this->assertNull(actual: DashboardCreateAction::validated(value: null));
		$this->assertNull(actual: DashboardCreateAction::validated(value: []));
	}//end testNothingMeansNoAction()

	/**
	 * A text label and a language map are kept, trimmed; extra keys are dropped.
	 *
	 * @return void
	 */
	public function testAValidActionIsKept(): void {
		$this->assertSame(
			expected: ['label' => 'Nieuwe lead', 'href' => '/index.php/apps/pipelinq/leads?action=create'],
			actual: DashboardCreateAction::validated(value: ['label' => ' Nieuwe lead ', 'href' => '/index.php/apps/pipelinq/leads?action=create', 'icon' => 'Plus'])
		);
		$this->assertSame(
			expected: ['label' => ['nl' => 'Nieuwe klus', 'en' => 'New job'], 'href' => '/index.php/apps/planninq/'],
			actual: DashboardCreateAction::validated(value: ['label' => ['nl' => 'Nieuwe klus', 'en' => 'New job'], 'href' => '/index.php/apps/planninq/'])
		);
	}//end testAValidActionIsKept()

	/**
	 * The refused shapes.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function refused(): array {
		return [
			'a text'                    => ['Nieuwe lead'],
			'no label'                  => [['href' => '/index.php/apps/pipelinq/']],
			'an empty label'            => [['label' => '  ', 'href' => '/index.php/apps/pipelinq/']],
			'a list as label'           => [['label' => ['Nieuwe lead'], 'href' => '/index.php/apps/pipelinq/']],
			'a bad language code'       => [['label' => ['Dutch' => 'Nieuwe lead'], 'href' => '/index.php/apps/pipelinq/']],
			'a too long label'          => [['label' => str_repeat(string: 'a', times: 65), 'href' => '/index.php/apps/pipelinq/']],
			'no href'                   => [['label' => 'Nieuwe lead']],
			'another host'              => [['label' => 'Nieuwe lead', 'href' => 'https://example.com/new']],
			'a protocol-relative href'  => [['label' => 'Nieuwe lead', 'href' => '//example.com/new']],
			'a script href'             => [['label' => 'Nieuwe lead', 'href' => 'javascript:alert(1)']],
			'a backslash href'          => [['label' => 'Nieuwe lead', 'href' => '/\\example.com']],
			'an href with a space'      => [['label' => 'Nieuwe lead', 'href' => '/index.php/apps/x y']],
		];
	}//end refused()

	/**
	 * Every malformed action is refused.
	 *
	 * @param mixed $value The action.
	 *
	 * @return void
	 */
	#[DataProvider('refused')]
	public function testAMalformedActionIsRefused(mixed $value): void {
		$this->expectException(exception: InvalidArgumentException::class);
		DashboardCreateAction::validated(value: $value);
	}//end testAMalformedActionIsRefused()
}//end class
