<?php

/**
 * DashboardActivitySettingsTest
 *
 * The four dashboard activity settings: which event each one governs, its name,
 * its place in the list and whether mail is on by default.
 *
 * @category  Test
 * @package   Unit\Activity\Settings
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

namespace Unit\Activity\Settings;

use OCA\LaunchPad\Activity\Extension;
use OCA\LaunchPad\Activity\Settings\DashboardAcknowledgedSetting;
use OCA\LaunchPad\Activity\Settings\DashboardPublishedSetting;
use OCA\LaunchPad\Activity\Settings\DashboardSharedSetting;
use OCA\LaunchPad\Activity\Settings\DashboardUpdatedSetting;
use OCA\LaunchPad\Activity\Settings\LaunchPadActivitySetting;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each setting names its event and text, and the shared base fixes the group and the defaults.
 */
#[CoversClass(DashboardAcknowledgedSetting::class)]
#[CoversClass(DashboardPublishedSetting::class)]
#[CoversClass(DashboardSharedSetting::class)]
#[CoversClass(DashboardUpdatedSetting::class)]
#[CoversClass(LaunchPadActivitySetting::class)]
final class DashboardActivitySettingsTest extends TestCase {

	/**
	 * Each setting: its class, event, name, priority and whether mail is on by default.
	 *
	 * @return array<string, array{class-string<LaunchPadActivitySetting>, string, string, int, bool}>
	 */
	public static function settings(): array {
		return [
			'published'    => [DashboardPublishedSetting::class, Extension::EVENT_PUBLISHED, 'A dashboard for your group is published', 51, true],
			'shared'       => [DashboardSharedSetting::class, Extension::EVENT_SHARED, 'A dashboard is shared with you', 50, true],
			'updated'      => [DashboardUpdatedSetting::class, Extension::EVENT_UPDATED, 'A dashboard shared with you is updated', 52, false],
			'acknowledged' => [
				DashboardAcknowledgedSetting::class,
				Extension::EVENT_ACKNOWLEDGED,
				'You acknowledge an announcement on a dashboard',
				53,
				false,
			],
		];
	}//end settings()

	/**
	 * A setting whose translator hands the English text back.
	 *
	 * @param class-string<LaunchPadActivitySetting> $class The setting.
	 *
	 * @return LaunchPadActivitySetting
	 */
	private function make(string $class): LaunchPadActivitySetting {
		$l10n = self::createStub(type: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new $class(l10n: $l10n);
	}//end make()

	/**
	 * Event, name, priority and mail default are each setting's own.
	 *
	 * @param class-string<LaunchPadActivitySetting> $class    The setting.
	 * @param string                                 $event    The event it governs.
	 * @param string                                 $name     Its shown name.
	 * @param int                                    $priority Its place in the list.
	 * @param bool                                   $mail     Whether mail is on by default.
	 *
	 * @return void
	 */
	#[DataProvider('settings')]
	public function testEachSettingNamesItsOwnEventTextAndDefaults(string $class, string $event, string $name, int $priority, bool $mail): void {
		$setting = $this->make(class: $class);

		$this->assertSame(expected: $event, actual: $setting->getIdentifier());
		$this->assertSame(expected: $name, actual: $setting->getName());
		$this->assertSame(expected: $priority, actual: $setting->getPriority());
		$this->assertSame(expected: $mail, actual: $setting->isDefaultEnabledMail());
	}//end testEachSettingNamesItsOwnEventTextAndDefaults()

	/**
	 * The notification default follows the mail default.
	 *
	 * @param class-string<LaunchPadActivitySetting> $class    The setting.
	 * @param string                                 $event    The event it governs.
	 * @param string                                 $name     Its shown name.
	 * @param int                                    $priority Its place in the list.
	 * @param bool                                   $mail     Whether mail is on by default.
	 *
	 * @return void
	 */
	#[DataProvider('settings')]
	public function testTheNotificationDefaultFollowsTheMailDefault(string $class, string $event, string $name, int $priority, bool $mail): void {
		$this->assertSame(expected: $mail, actual: $this->make(class: $class)->isDefaultEnabledNotification());
	}//end testTheNotificationDefaultFollowsTheMailDefault()

	/**
	 * Every setting sits in the Launchpad group, streams cannot be turned off, and mail and notifications can.
	 *
	 * @return void
	 */
	public function testTheBaseFixesTheGroupAndWhatCanBeChanged(): void {
		$setting = $this->make(class: DashboardSharedSetting::class);

		$this->assertSame(expected: 'launchpad', actual: $setting->getGroupIdentifier());
		$this->assertSame(expected: 'Launchpad', actual: $setting->getGroupName());
		$this->assertFalse(condition: $setting->canChangeStream());
		$this->assertTrue(condition: $setting->isDefaultEnabledStream());
		$this->assertTrue(condition: $setting->canChangeNotification());
		$this->assertTrue(condition: $setting->canChangeMail());
	}//end testTheBaseFixesTheGroupAndWhatCanBeChanged()
}//end class
