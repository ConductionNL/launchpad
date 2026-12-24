<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Controller;

use OCA\LaunchPad\Service\PreferenceKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A preference is stored as the Nextcloud user value 'pref_' + key, and Nextcloud throws
 * (a 500 page) on a key over 64 characters: a long key must be cut so the stored key fits.
 */
#[CoversClass(\OCA\LaunchPad\Service\PreferenceKey::class)]
class PreferenceKeyLengthTest extends TestCase {
	public function testALongKeyIsCutSoTheStoredKeyFitsNextcloudsLimit(): void {
		$stored = (new PreferenceKey())->stored(str_repeat('a', 100));

		$this->assertSame('pref_'.str_repeat('a', 59), $stored);
		$this->assertLessThanOrEqual(64, strlen($stored));
	}
}
