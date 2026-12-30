<?php

/**
 * AdminSettingValueChecks test.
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

use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\AdminSettingValueChecks;
use PHPUnit\Framework\TestCase;

/**
 * The checks reject or normalise what an administrator submits.
 */
class AdminSettingValueChecksTest extends TestCase {

	private AdminSettingValueChecks $checks;

	protected function setUp(): void {
		$this->checks = new AdminSettingValueChecks();
	}//end setUp()

	public function testQuotaIsClampedToItsRange(): void {
		$this->assertSame(0, $this->checks->clampQuota(value: 'abc'));
		$this->assertSame(0, $this->checks->clampQuota(value: -5));
		$this->assertSame(42, $this->checks->clampQuota(value: '42'));
		$this->assertSame(AdminSettingsService::QUOTA_MAX, $this->checks->clampQuota(value: 999999));
	}//end testQuotaIsClampedToItsRange()

	public function testQuicksearchFallbackTargets(): void {
		$this->assertTrue($this->checks->isValidQuicksearchFallbackTarget(value: 'none'));
		$this->assertTrue($this->checks->isValidQuicksearchFallbackTarget(value: 'unified-search'));
		$this->assertTrue($this->checks->isValidQuicksearchFallbackTarget(value: 'https://search.example.com/?q={query}'));
		$this->assertFalse($this->checks->isValidQuicksearchFallbackTarget(value: null));
		$this->assertFalse($this->checks->isValidQuicksearchFallbackTarget(value: 'javascript:alert(1)'));
	}//end testQuicksearchFallbackTargets()

	public function testPinnedCommunitiesAreTrimmedAndDeduplicated(): void {
		$this->assertSame(['abcd1234', 'wxyz9876'], $this->checks->normalisePinnedCommunities(tokens: [' abcd1234 ', '', 'abcd1234', 'wxyz9876']));
	}//end testPinnedCommunitiesAreTrimmedAndDeduplicated()

	public function testAPinnedEntryThatIsNoTokenIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->checks->normalisePinnedCommunities(tokens: ['NOT A TOKEN']);
	}//end testAPinnedEntryThatIsNoTokenIsRefused()

	public function testTooManyPinnedCommunitiesAreRefused(): void {
		$tokens = [];
		for ($i = 0; $i <= AdminSettingValueChecks::PINNED_COMMUNITIES_MAX; $i++) {
			$tokens[] = 'token' . str_pad((string)$i, 4, '0', STR_PAD_LEFT);
		}

		$this->expectException(InvalidArgumentException::class);
		$this->checks->normalisePinnedCommunities(tokens: $tokens);
	}//end testTooManyPinnedCommunitiesAreRefused()

	public function testExtensionsAreNormalisedAndFallBackToTheDefault(): void {
		$this->assertSame(['pdf', 'txt'], $this->checks->normaliseExtensions(input: ['.PDF', 'txt', 'pdf']));
		$this->assertSame(AdminSettingsService::DEFAULT_LINK_CREATE_FILE_EXTENSIONS, $this->checks->normaliseExtensions(input: ['', '../x']));
	}//end testExtensionsAreNormalisedAndFallBackToTheDefault()

	public function testSharingModesAndRecipientScopes(): void {
		$this->assertTrue($this->checks->isSharingMode(value: 'groups'));
		$this->assertFalse($this->checks->isSharingMode(value: 'some'));
		$this->assertTrue($this->checks->isRecipientScope(value: 'shared-groups'));
		$this->assertFalse($this->checks->isRecipientScope(value: 'anyone'));
	}//end testSharingModesAndRecipientScopes()

	public function testSharePermissionLevelsMirrorTheDashboardLevels(): void {
		$this->assertSame([Dashboard::PERMISSION_VIEW_ONLY, Dashboard::PERMISSION_ADD_ONLY, Dashboard::PERMISSION_FULL], AdminSettingsService::VALID_SHARE_PERMISSION_LEVELS);
	}//end testSharePermissionLevelsMirrorTheDashboardLevels()
}//end class
