<?php

/**
 * AnnouncementDelegationController test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\AnnouncementDelegationController;
use OCA\LaunchPad\Service\AnnouncementDelegation;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The groups holding the announcements setting, as the service reads them.
 */
#[CoversClass(\OCA\LaunchPad\Controller\AnnouncementDelegationController::class)]
class AnnouncementDelegationControllerTest extends TestCase {

	/**
	 * The index answers the delegated groups unchanged.
	 *
	 * @return void
	 */
	public function testIndexAnswersTheDelegatedGroups(): void {
		$groups = ['available' => true, 'groups' => [['id' => 'comms', 'displayName' => 'Communicatie']]];
		$delegation = $this->createMock(AnnouncementDelegation::class);
		$delegation->expects($this->once())->method('groups')->willReturn($groups);

		$response = (new AnnouncementDelegationController(request: $this->createMock(IRequest::class), delegation: $delegation))->index();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: $groups, actual: $response->getData());
	}//end testIndexAnswersTheDelegatedGroups()
}//end class
