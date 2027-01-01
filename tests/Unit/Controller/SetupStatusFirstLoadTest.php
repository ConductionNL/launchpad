<?php

/**
 * SetupStatusFirstLoadTest
 *
 * @category  Test
 * @package   Unit\Service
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

namespace Unit\Controller;

use Exception;
use OCA\LaunchPad\Controller\LaunchPadAdminDelegation;
use OCA\LaunchPad\Controller\SetupStatusFirstLoad;
use OCA\LaunchPad\Service\SetupStatusDocument;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The setup status carried in the first page load: the document for an admin,
 * nothing for a delegated admin or on failure, and a forbidden marker for
 * everyone else.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
#[CoversClass(SetupStatusFirstLoad::class)]
class SetupStatusFirstLoadTest extends TestCase {

	/**
	 * The document builder.
	 *
	 * @var SetupStatusDocument&Stub
	 */
	private SetupStatusDocument $document;

	/**
	 * The group manager.
	 *
	 * @var IGroupManager&Stub
	 */
	private IGroupManager $groups;

	/**
	 * The delegation check.
	 *
	 * @var LaunchPadAdminDelegation&Stub
	 */
	private LaunchPadAdminDelegation $delegation;

	/**
	 * Set up the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->document   = $this->createStub(SetupStatusDocument::class);
		$this->groups     = $this->createStub(IGroupManager::class);
		$this->delegation = $this->createStub(LaunchPadAdminDelegation::class);
	}//end setUp()

	/**
	 * The first load under test.
	 *
	 * @param LoggerInterface|null $logger The logger, a stub by default.
	 *
	 * @return SetupStatusFirstLoad
	 */
	private function load(?LoggerInterface $logger=null): SetupStatusFirstLoad {
		return new SetupStatusFirstLoad(
			document: $this->document,
			groups: $this->groups,
			delegation: $this->delegation,
			logger: ($logger ?? $this->createStub(LoggerInterface::class))
		);
	}//end load()

	/**
	 * Nobody signed in gets nothing, and nothing is asked.
	 *
	 * @return void
	 */
	public function testNobodyGetsNothing(): void {
		$this->assertNull(actual: $this->load()->firstLoad(userId: ''));
	}//end testNobodyGetsNothing()

	/**
	 * An admin gets the setup status document.
	 *
	 * @return void
	 */
	public function testAnAdminGetsTheDocument(): void {
		$this->groups->method('isAdmin')->willReturn(true);
		$this->document->method('build')->willReturn(['steps' => ['one']]);

		$this->assertSame(expected: ['steps' => ['one']], actual: $this->load()->firstLoad(userId: 'ann'));
	}//end testAnAdminGetsTheDocument()

	/**
	 * A delegated admin gets nothing carried; the page asks the API itself.
	 *
	 * @return void
	 */
	public function testADelegatedAdminGetsNothing(): void {
		$this->groups->method('isAdmin')->willReturn(false);
		$this->delegation->method('isDelegated')->willReturn(true);

		$this->assertNull(actual: $this->load()->firstLoad(userId: 'ann'));
	}//end testADelegatedAdminGetsNothing()

	/**
	 * Anyone else is marked forbidden.
	 *
	 * @return void
	 */
	public function testAnyoneElseIsForbidden(): void {
		$this->groups->method('isAdmin')->willReturn(false);
		$this->delegation->method('isDelegated')->willReturn(false);

		$this->assertSame(expected: ['forbidden' => true], actual: $this->load()->firstLoad(userId: 'bob'));
	}//end testAnyoneElseIsForbidden()

	/**
	 * A failure is left out with a warning, not shown as forbidden.
	 *
	 * @return void
	 */
	public function testAFailureIsLeftOutWithAWarning(): void {
		$this->groups->method('isAdmin')->willThrowException(new Exception('group backend down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'LaunchPad: setup status left out of the page: group backend down',
			['app' => 'launchpad']
		);

		$this->assertNull(actual: $this->load(logger: $logger)->firstLoad(userId: 'ann'));
	}//end testAFailureIsLeftOutWithAWarning()
}//end class
