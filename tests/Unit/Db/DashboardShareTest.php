<?php

/**
 * DashboardShare Entity Test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Db
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace Unit\Db;

use OCA\LaunchPad\Db\DashboardShare;
use PHPUnit\Framework\TestCase;

class DashboardShareTest extends TestCase {
	public function testRecipientsAreSplitByKindInShareOrderSkippingEmptyOnes(): void {
		$shares = [
			$this->share(with: 'bob', type: DashboardShare::SHARE_TYPE_USER),
			$this->share(with: 'staff', type: DashboardShare::SHARE_TYPE_GROUP),
			$this->share(with: '', type: DashboardShare::SHARE_TYPE_USER),
			$this->share(with: 'ann', type: DashboardShare::SHARE_TYPE_USER),
		];

		$this->assertSame(
			['users' => ['bob', 'ann'], 'groups' => ['staff']],
			DashboardShare::recipientsOf(shares: $shares)
		);
	}

	public function testNoSharesHaveNoRecipients(): void {
		$this->assertSame(['users' => [], 'groups' => []], DashboardShare::recipientsOf(shares: []));
	}

	private function share(string $with, string $type): DashboardShare {
		$share = new DashboardShare();
		$share->setShareWith($with);
		$share->setShareType($type);

		return $share;
	}
}
