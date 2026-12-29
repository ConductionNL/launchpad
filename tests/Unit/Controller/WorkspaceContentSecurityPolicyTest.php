<?php

/**
 * Unit tests for the workspace content-security policy.
 *
 * @category Test
 * @package  Unit\Controller
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\WorkspaceContentSecurityPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WorkspaceContentSecurityPolicy::class)]
class WorkspaceContentSecurityPolicyTest extends TestCase {

	public function testPolicyAllowsTheEmbedAndTileHosts(): void {
		$policy = (new WorkspaceContentSecurityPolicy())->build()->buildPolicy();

		foreach (['https://www.youtube.com', 'https://www.youtube-nocookie.com', 'https://player.vimeo.com'] as $frame) {
			$this->assertMatchesRegularExpression('/frame-src[^;]*' . preg_quote($frame, '/') . '/', $policy);
		}

		foreach (['https://i.ytimg.com', 'https://i.vimeocdn.com', 'https://*.tile.openstreetmap.org'] as $image) {
			$this->assertMatchesRegularExpression('/img-src[^;]*' . preg_quote($image, '/') . '/', $policy);
		}
	}

	public function testPolicyDoesNotOpenOtherFrameHosts(): void {
		$policy = (new WorkspaceContentSecurityPolicy())->build()->buildPolicy();

		$this->assertDoesNotMatchRegularExpression('/frame-src[^;]*example\.org/', $policy);
	}
}
