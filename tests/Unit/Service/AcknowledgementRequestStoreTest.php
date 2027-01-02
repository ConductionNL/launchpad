<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\AcknowledgementRequestDraft;
use OCA\LaunchPad\Service\AcknowledgementRequestStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The audience of one announcement version is saved as one object that later saves update.
 *
 * @spec openspec/changes/acknowledgements-report-template/proposal.md
 */
#[CoversClass(AcknowledgementRequestStore::class)]
#[UsesClass(\OCA\LaunchPad\Service\AcknowledgementRequestDraft::class)]
class AcknowledgementRequestStoreTest extends TestCase {

	/**
	 * The same key and version always name the same object, and another version names another.
	 *
	 * @return void
	 */
	public function testTheSameVersionNamesTheSameObject(): void {
		$one   = AcknowledgementRequestStore::requestOf(new AcknowledgementRequestDraft('policy', 2, ['anna'], null), '2026-12-28T10:00:00+00:00');
		$again = AcknowledgementRequestStore::requestOf(new AcknowledgementRequestDraft('policy', 2, ['anna', 'bram'], null), '2026-12-29T10:00:00+00:00');
		$next  = AcknowledgementRequestStore::requestOf(new AcknowledgementRequestDraft('policy', 3, ['anna'], null), '2026-12-28T10:00:00+00:00');

		$this->assertSame($one['uuid'], $again['uuid']);
		$this->assertNotSame($one['uuid'], $next['uuid']);
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $one['uuid']);
	}//end testTheSameVersionNamesTheSameObject()

	/**
	 * The object carries the audience as a list and the deadline only when there is one.
	 *
	 * @return void
	 */
	public function testTheObjectCarriesTheAudienceAndAnOptionalDeadline(): void {
		$without = AcknowledgementRequestStore::requestOf(new AcknowledgementRequestDraft('policy', 1, [3 => 'bram', 7 => 'anna'], null), '2026-12-28T10:00:00+00:00');
		$with    = AcknowledgementRequestStore::requestOf(new AcknowledgementRequestDraft('policy', 1, ['anna'], '2027-01-15T00:00:00+00:00'), '2026-12-28T10:00:00+00:00');

		$this->assertSame(['bram', 'anna'], $without['object']['audience']);
		$this->assertArrayNotHasKey('deadline', $without['object']);
		$this->assertSame('2027-01-15T00:00:00+00:00', $with['object']['deadline']);
		$this->assertSame('policy', $with['object']['announcementKey']);
		$this->assertSame(1, $with['object']['contentVersion']);
	}//end testTheObjectCarriesTheAudienceAndAnOptionalDeadline()

	/**
	 * A deadline stored as a date or a date and time reaches the register as ISO 8601, so the schema accepts it.
	 *
	 * @return void
	 */
	public function testAStoredDeadlineIsWrittenAsIso8601(): void {
		$date = AcknowledgementRequestStore::requestOf(new AcknowledgementRequestDraft('policy', 1, ['anna'], '2027-01-15'), '2026-12-28T10:00:00+00:00');
		$time = AcknowledgementRequestStore::requestOf(new AcknowledgementRequestDraft('policy', 1, ['anna'], '2027-01-15 08:30:00'), '2026-12-28T10:00:00+00:00');
		$bad  = AcknowledgementRequestStore::requestOf(new AcknowledgementRequestDraft('policy', 1, ['anna'], 'not a date'), '2026-12-28T10:00:00+00:00');

		$this->assertMatchesRegularExpression('/^2027-01-15T00:00:00[+-]\d{2}:\d{2}$/', $date['object']['deadline']);
		$this->assertMatchesRegularExpression('/^2027-01-15T08:30:00[+-]\d{2}:\d{2}$/', $time['object']['deadline']);
		$this->assertArrayNotHasKey('deadline', $bad['object']);
	}//end testAStoredDeadlineIsWrittenAsIso8601()

	/**
	 * A save goes to OpenRegister as a system write, updating the object the uuid names.
	 *
	 * @return void
	 */
	public function testASaveUpdatesTheObjectTheUuidNames(): void {
		$service = new class {
			/** @var list<mixed> */
			public array $calls = [];

			public function saveObject(array $object, object $options, bool $_rbac, bool $_multitenancy): array {
				$this->calls[] = [$object, $options->uuid, $_rbac, $_multitenancy];
				return $object;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($service);
		$store = new AcknowledgementRequestStore($container, static fn (string $uuid): object => (object)['uuid' => $uuid]);

		$store->save('abc', ['announcementKey' => 'policy']);

		$this->assertSame([[['announcementKey' => 'policy'], 'abc', false, false]], $service->calls);
	}//end testASaveUpdatesTheObjectTheUuidNames()

	/**
	 * Without OpenRegister a save is refused with a clear error.
	 *
	 * @return void
	 */
	public function testASaveWithoutOpenRegisterIsRefused(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('missing'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('need OpenRegister');
		(new AcknowledgementRequestStore($container))->save('abc', []);
	}//end testASaveWithoutOpenRegisterIsRefused()

	/**
	 * A failing save is reported as a save error, not as the raw failure.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsReported(): void {
		$service = new class {
			public function saveObject(array $object, object $options, bool $_rbac, bool $_multitenancy): array {
				throw new RuntimeException('validation failed');
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($service);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('could not be saved');
		(new AcknowledgementRequestStore($container, static fn (string $uuid): object => (object)['uuid' => $uuid]))->save('abc', []);
	}//end testAFailingSaveIsReported()
}//end class
