<?php

/**
 * StoredAdminSettings test.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\AdminSettingKey;
use OCA\LaunchPad\Service\SharingLimits;
use OCA\LaunchPad\Service\StoredAdminSettings;
use PHPUnit\Framework\TestCase;

/**
 * Every reader turns a missing or hand-edited stored value into the safe default.
 */
class StoredAdminSettingsTest extends TestCase {

	private StoredAdminSettings $stored;

	protected function setUp(): void {
		$this->stored = new StoredAdminSettings();
	}//end setUp()

	public function testCommunityTokensAreLowercaseLettersAndDigitsOfFourToThirty(): void {
		$this->assertTrue($this->stored->isCommunityToken(token: 'abcd1234'));
		$this->assertFalse($this->stored->isCommunityToken(token: 'abc'));
		$this->assertFalse($this->stored->isCommunityToken(token: str_repeat('a', 31)));
		$this->assertFalse($this->stored->isCommunityToken(token: 'ABCD1234'));
		$this->assertFalse($this->stored->isCommunityToken(token: 12345));
	}//end testCommunityTokensAreLowercaseLettersAndDigitsOfFourToThirty()

	public function testPinnedCommunitiesDropNonTokensAndDuplicatesAndStopAtTheMaximum(): void {
		$this->assertSame([], $this->stored->pinnedCommunities(stored: 'abcd1234'));
		$this->assertSame(
			['abcd1234', 'efgh5678'],
			$this->stored->pinnedCommunities(stored: ['abcd1234', 'NOT A TOKEN', 'abcd1234', 42, 'efgh5678'])
		);

		$many = array_map(static fn (int $i): string => sprintf('room%04d', $i), range(1, 25));
		$this->assertSame(
			array_slice($many, 0, StoredAdminSettings::PINNED_COMMUNITIES_MAX),
			$this->stored->pinnedCommunities(stored: $many)
		);
	}//end testPinnedCommunitiesDropNonTokensAndDuplicatesAndStopAtTheMaximum()

	public function testPlainListReindexesAListAndEmptiesAnythingElse(): void {
		$this->assertSame(['a', 'b'], $this->stored->plainList(stored: [3 => 'a', 7 => 'b']));
		$this->assertSame([], $this->stored->plainList(stored: null));
		$this->assertSame([], $this->stored->plainList(stored: 'a'));
	}//end testPlainListReindexesAListAndEmptiesAnythingElse()

	public function testGroupIdsBecomeStringsWithoutEmptyEntries(): void {
		$this->assertSame(['staff', '12'], $this->stored->groupIds(value: ['staff', '', 12]));
		$this->assertSame([], $this->stored->groupIds(value: 'staff'));
	}//end testGroupIdsBecomeStringsWithoutEmptyEntries()

	public function testAnUnknownRecipientScopeReadsAsEveryone(): void {
		$this->assertSame(SharingLimits::SCOPE_SHARED_GROUPS, $this->stored->recipientScope(value: SharingLimits::SCOPE_SHARED_GROUPS));
		$this->assertSame(SharingLimits::SCOPE_EVERYONE, $this->stored->recipientScope(value: 'friends'));
		$this->assertSame(SharingLimits::SCOPE_EVERYONE, $this->stored->recipientScope(value: null));
	}//end testAnUnknownRecipientScopeReadsAsEveryone()

	public function testAllowedModeIsNobodyWhenStoredThenGroupsWhenSetElseEveryone(): void {
		$none = AdminSettingKey::SHARING_ALLOWED->value;
		$groups = AdminSettingKey::SHARING_ALLOWED_GROUPS->value;

		$this->assertSame(SharingLimits::ALLOWED_NONE, $this->stored->allowedMode(settings: [$none => SharingLimits::ALLOWED_NONE, $groups => ['staff']]));
		$this->assertSame(SharingLimits::ALLOWED_GROUPS, $this->stored->allowedMode(settings: [$groups => ['staff']]));
		$this->assertSame(SharingLimits::ALLOWED_EVERYONE, $this->stored->allowedMode(settings: [$groups => ['']]));
		$this->assertSame(SharingLimits::ALLOWED_EVERYONE, $this->stored->allowedMode(settings: []));
	}//end testAllowedModeIsNobodyWhenStoredThenGroupsWhenSetElseEveryone()

	public function testLeaverHandoverKeepsOnlyItsStoredShape(): void {
		$this->assertSame(
			['manager' => true, 'fallbackUid' => 'archive'],
			$this->stored->leaverHandover(value: ['manager' => true, 'fallbackUid' => '  archive ', 'extra' => 1])
		);
		$this->assertSame(
			['manager' => false, 'fallbackUid' => ''],
			$this->stored->leaverHandover(value: ['manager' => 'yes', 'fallbackUid' => 7])
		);
		$this->assertSame(['manager' => false, 'fallbackUid' => ''], $this->stored->leaverHandover(value: 'archive'));
	}//end testLeaverHandoverKeepsOnlyItsStoredShape()

	public function testOfficeNetworksKeepOnlyStrings(): void {
		$this->assertSame(['10.0.0.0/8', '192.168.1.0/24'], $this->stored->officeNetworks(stored: ['10.0.0.0/8', 5, '192.168.1.0/24']));
		$this->assertSame([], $this->stored->officeNetworks(stored: '10.0.0.0/8'));
	}//end testOfficeNetworksKeepOnlyStrings()

	public function testASwitchIsOnUnlessStoredAsFalse(): void {
		$key = AdminSettingKey::PUBLIC_LINKS_ALLOWED;

		$this->assertTrue($this->stored->onUnlessOff(settings: [], key: $key));
		$this->assertTrue($this->stored->onUnlessOff(settings: [$key->value => 0], key: $key));
		$this->assertFalse($this->stored->onUnlessOff(settings: [$key->value => false], key: $key));
	}//end testASwitchIsOnUnlessStoredAsFalse()
}//end class
