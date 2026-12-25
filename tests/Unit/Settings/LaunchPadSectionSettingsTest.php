<?php

/**
 * LaunchPadSectionSettings and AdminTabs fragment test
 *
 * Pins what every delegable Launchpad settings class shares (the
 * `launchpad` section, no authorised app config) and which fragment an
 * old or renamed tab address opens (REQ-ADM-033, REQ-ADM-034).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Settings;

use OCA\LaunchPad\Settings\AdminTabs;
use OCA\LaunchPad\Settings\LaunchPadSectionSettings;
use OCP\AppFramework\Http\TemplateResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Settings\LaunchPadSectionSettings::class)]
#[CoversClass(\OCA\LaunchPad\Settings\AdminTabs::class)]
class LaunchPadSectionSettingsTest extends TestCase {

	public function testEverySectionSettingSitsInTheLaunchpadSectionWithoutAppConfig(): void {
		$settings = new class() extends LaunchPadSectionSettings {
			public function getForm(): TemplateResponse {
				return new TemplateResponse('launchpad', 'admin');
			}

			public function getPriority(): int {
				return 1;
			}

			public function getName(): ?string {
				return null;
			}
		};

		$this->assertSame(expected: 'launchpad', actual: $settings->getSection());
		$this->assertSame(expected: [], actual: $settings->getAuthorizedAppConfig());
	}//end testEverySectionSettingSitsInTheLaunchpadSectionWithoutAppConfig()

	public function testARenamedTabOpensItsNewName(): void {
		$this->assertSame(expected: 'versions-analytics', actual: AdminTabs::fragment(tab: 'versioning-audit'));
		$this->assertSame(expected: 'controls', actual: AdminTabs::fragment(tab: 'operations'));
		$this->assertSame(expected: 'embeds', actual: AdminTabs::fragment(tab: 'embeds'));
		$this->assertSame(expected: 'general', actual: AdminTabs::fragment(tab: 'no-such-tab'));
	}//end testARenamedTabOpensItsNewName()
}//end class
