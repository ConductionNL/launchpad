<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Acknowledgement;
use OCA\LaunchPad\Service\AcknowledgementReceiptStore;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Receipts are saved in the launchpad register as a system write.
 *
 * @spec openspec/changes/acknowledgements-report-template/proposal.md
 */
#[CoversClass(AcknowledgementReceiptStore::class)]
#[UsesClass(\OCA\LaunchPad\Db\Acknowledgement::class)]
class AcknowledgementReceiptStoreTest extends TestCase {

	/**
	 * A receipt is saved on the receipt schema of the launchpad register, outside any user's rights.
	 *
	 * @return void
	 */
	public function testAReceiptIsSavedOnTheReceiptSchema(): void {
		$service = new class {
			/** @var list<mixed> */
			public array $calls = [];

			public function setRegister(string $register): self {
				$this->calls[] = ['register', $register];
				return $this;
			}

			public function setSchema(string $schema): self {
				$this->calls[] = ['schema', $schema];
				return $this;
			}

			public function saveObject(array $object, bool $_rbac, bool $_multitenancy): array {
				$this->calls[] = ['save', $object, $_rbac, $_multitenancy];
				return $object;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($service);

		(new AcknowledgementReceiptStore($container))->save(['userId' => 'anna']);

		$this->assertSame(
			[['register', 'launchpad'], ['schema', 'acknowledgement_receipt'], ['save', ['userId' => 'anna'], false, false]],
			$service->calls
		);
	}//end testAReceiptIsSavedOnTheReceiptSchema()

	/**
	 * Without OpenRegister the save fails loudly, so the copy keeps its place.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheSaveFails(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no service'));

		$this->expectException(RuntimeException::class);
		(new AcknowledgementReceiptStore($container))->save(['userId' => 'anna']);
	}//end testWithoutOpenRegisterTheSaveFails()

	/**
	 * Before the one-off copy has finished, a new receipt is left to the copy and not written now.
	 *
	 * @return void
	 */
	public function testANewReceiptWaitsForTheCopy(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueBool')->with('launchpad', AcknowledgementReceiptStore::COPIED)->willReturn(false);

		$this->assertFalse((new AcknowledgementReceiptStore($container, $config))->recordNew($this->receipt()));
		$this->assertFalse((new AcknowledgementReceiptStore($container))->recordNew($this->receipt()));
	}//end testANewReceiptWaitsForTheCopy()

	/**
	 * Once the copy has finished, a new receipt is saved with its four fields.
	 *
	 * @return void
	 */
	public function testANewReceiptIsSavedOnceTheCopyHasFinished(): void {
		$service = new class {
			/** @var list<mixed> */
			public array $saved = [];

			public function setRegister(string $register): self {
				return $this;
			}

			public function setSchema(string $schema): self {
				return $this;
			}

			public function saveObject(array $object, bool $_rbac, bool $_multitenancy): array {
				$this->saved[] = $object;
				return $object;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($service);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueBool')->with('launchpad', AcknowledgementReceiptStore::COPIED)->willReturn(true);

		$this->assertTrue((new AcknowledgementReceiptStore($container, $config))->recordNew($this->receipt()));
		$this->assertSame(
			[['announcementKey' => 'ak-1', 'contentVersion' => 2, 'userId' => 'anna', 'acknowledgedAt' => '2026-12-28T10:00:00+00:00']],
			$service->saved
		);
	}//end testANewReceiptIsSavedOnceTheCopyHasFinished()

	/**
	 * A stored receipt.
	 *
	 * @return Acknowledgement The receipt.
	 */
	private function receipt(): Acknowledgement {
		$row = new Acknowledgement();
		$row->setAnnouncementKey('ak-1');
		$row->setContentVersion(2);
		$row->setUserId('anna');
		$row->setAcknowledgedAt(new \DateTime('2026-12-28T10:00:00+00:00'));
		return $row;
	}//end receipt()
}//end class
