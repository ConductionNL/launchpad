<?php

/**
 * DashboardAudienceTest
 *
 * REQ-PUB-002: a dashboard has readers when it has a share, a public link,
 * a kiosk link, an embed token, a group audience, is a template, or has a
 * child; without any it publishes on save.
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
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-dashboard-nobody-else-can-see-publishes-on-save-req-pub-002
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardShare;
use OCA\LaunchPad\Db\DashboardShareMapper;
use OCA\LaunchPad\Db\KioskPlaylist;
use OCA\LaunchPad\Db\KioskPlaylistMapper;
use OCA\LaunchPad\Db\PublicShare;
use OCA\LaunchPad\Db\PublicShareMapper;
use OCA\LaunchPad\Service\DashboardAudience;
use OCA\LaunchPad\Service\Embed\EmbedTokenService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Each kind of reader, and none.
 */
class DashboardAudienceTest extends TestCase {

	/**
	 * A private personal dashboard.
	 *
	 * @return Dashboard
	 */
	private static function personal(): Dashboard {
		$d = new Dashboard();
		$d->setId(3);
		$d->setUuid('mijn-week');
		$d->setUserId('sanne');
		$d->setType(Dashboard::TYPE_USER);
		return $d;
	}//end personal()

	/**
	 * The audience over the given lookups.
	 *
	 * @param array<string, mixed> $found What each lookup answers.
	 *
	 * @return DashboardAudience
	 */
	private function audience(array $found=[]): DashboardAudience {
		$dashboards = $this->createMock(originalClassName: DashboardMapper::class);
		$dashboards->method('findByParent')->willReturn($found['children'] ?? []);
		$shares = $this->createMock(originalClassName: DashboardShareMapper::class);
		if (($found['sharesFail'] ?? false) === true) {
			$shares->method('findByDashboardId')->willThrowException(new RuntimeException('db gone'));
		} else {
			$shares->method('findByDashboardId')->willReturn($found['shares'] ?? []);
		}

		$public = $this->createMock(originalClassName: PublicShareMapper::class);
		$public->method('findByDashboardUuid')->willReturn($found['public'] ?? []);
		$kiosk = $this->createMock(originalClassName: KioskPlaylistMapper::class);
		$kiosk->method('findActiveScreenLink')->willReturn($found['kiosk'] ?? null);

		$container = null;
		if (array_key_exists('tokens', $found) === true) {
			$embeds = $this->createMock(originalClassName: EmbedTokenService::class);
			if ($found['tokens'] === 'fail') {
				$embeds->method('listTokens')->willThrowException(new RuntimeException('no store'));
			} else {
				$embeds->method('listTokens')->willReturn($found['tokens']);
			}

			$container = $this->createMock(originalClassName: ContainerInterface::class);
			$container->method('get')->willReturn($embeds);
		}

		return new DashboardAudience(
			dashboards: $dashboards,
			shares: $shares,
			publicShares: $public,
			kiosk: $kiosk,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			container: $container
		);
	}//end audience()

	/**
	 * A private personal dashboard has no readers, also when the token store is unreadable.
	 *
	 * @return void
	 */
	public function testAPrivatePersonalDashboardHasNoReaders(): void {
		$this->assertFalse(condition: $this->audience()->hasReaders(dashboard: self::personal()));
		$this->assertFalse(condition: $this->audience(found: ['tokens' => 'fail'])->hasReaders(dashboard: self::personal()));
		$this->assertFalse(
			condition: $this->audience(found: ['tokens' => [['subject' => ['type' => 'widget', 'id' => 'mijn-week']]]])
				->hasReaders(dashboard: self::personal())
		);
	}//end testAPrivatePersonalDashboardHasNoReaders()

	/**
	 * Every kind of reader counts.
	 *
	 * @return void
	 */
	public function testEveryKindOfReaderCounts(): void {
		$d = self::personal();
		$this->assertTrue(condition: $this->audience(found: ['shares' => [new DashboardShare()]])->hasReaders(dashboard: $d));
		$this->assertTrue(condition: $this->audience(found: ['public' => [new PublicShare()]])->hasReaders(dashboard: $d));
		$this->assertTrue(condition: $this->audience(found: ['kiosk' => new KioskPlaylist()])->hasReaders(dashboard: $d));
		$this->assertTrue(condition: $this->audience(found: ['children' => [new Dashboard()]])->hasReaders(dashboard: $d));
		$this->assertTrue(
			condition: $this->audience(found: ['tokens' => [['subject' => ['type' => 'dashboard', 'id' => 'mijn-week']]]])
				->hasReaders(dashboard: $d)
		);
	}//end testEveryKindOfReaderCounts()

	/**
	 * A group dashboard, target groups and a template have readers by their row.
	 *
	 * @return void
	 */
	public function testTheRowNamesAnAudience(): void {
		$group = self::personal();
		$group->setType(Dashboard::TYPE_GROUP_SHARED);
		$this->assertTrue(condition: $this->audience()->hasReaders(dashboard: $group));

		$template = self::personal();
		$template->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$this->assertTrue(condition: $this->audience()->hasReaders(dashboard: $template));

		$targeted = self::personal();
		$targeted->setTargetGroups('["communicatie"]');
		$this->assertTrue(condition: $this->audience()->hasReaders(dashboard: $targeted));

		$grouped = self::personal();
		$grouped->setGroupId('communicatie');
		$this->assertTrue(condition: $this->audience()->hasReaders(dashboard: $grouped));
	}//end testTheRowNamesAnAudience()

	/**
	 * A lookup that fails counts as readers, so a draft never goes live by accident.
	 *
	 * @return void
	 */
	public function testAFailedLookupCountsAsReaders(): void {
		$this->assertTrue(condition: $this->audience(found: ['sharesFail' => true])->hasReaders(dashboard: self::personal()));
	}//end testAFailedLookupCountsAsReaders()
}//end class
