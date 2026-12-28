<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\AcknowledgementReceiptStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Receipts are saved in the launchpad register as a system write.
 *
 * @spec openspec/changes/acknowledgements-report-template/proposal.md
 */
#[CoversClass(AcknowledgementReceiptStore::class)]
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
}//end class
