<?php

/**
 * SigningKeyService test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/embedded-analytics/tasks.md#task-4
 */

declare(strict_types=1);

namespace Unit\Service\Embed;

use OCA\LaunchPad\Entity\SigningKey;
use OCA\LaunchPad\Service\Embed\EmbedObjectStore;
use OCA\LaunchPad\Service\Embed\JoseEncoding;
use OCA\LaunchPad\Service\Embed\JwtSigningService;
use OCA\LaunchPad\Service\Embed\SigningKeyService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Security\ICrypto;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Unit\Service\Embed\Support\InMemoryObjectService;

/**
 * Rotation keeps untouched keys, stores the changed and the new one, and a
 * private key that cannot be decrypted reads as ''.
 */
#[CoversClass(SigningKeyService::class)]
#[CoversClass(SigningKey::class)]
#[UsesClass(EmbedObjectStore::class)]
#[UsesClass(JwtSigningService::class)]
#[UsesClass(JoseEncoding::class)]
class SigningKeyServiceTest extends TestCase {

	private InMemoryObjectService $objects;

	private EmbedObjectStore $store;

	/**
	 * The ciphertexts encrypt() produced, in order.
	 *
	 * @var list<string>
	 */
	private array $encrypted = [];

	/**
	 * The service over the real signing chain and an in-memory register.
	 *
	 * @return SigningKeyService
	 */
	private function service(): SigningKeyService {
		$this->objects = new InMemoryObjectService();
		$container     = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->objects);
		$this->store = new EmbedObjectStore($container);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1779460200);

		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('encrypt')->willReturnCallback(function (string $plain): string {
			$cipher            = 'enc:' . base64_encode($plain);
			$this->encrypted[] = $cipher;
			return $cipher;
		});
		$crypto->method('decrypt')->willReturnCallback(static function (string $cipher): string {
			if (str_starts_with($cipher, 'enc:') === false) {
				throw new RuntimeException('HMAC does not match.');
			}

			return (string)base64_decode(substr($cipher, 4));
		});

		return new SigningKeyService($this->store, new JwtSigningService(time: $time), $crypto);
	}//end service()

	/**
	 * Rotation turns the active key retiring and adds a new active key; a
	 * retired key that does not change is answered as it was, not stored again.
	 *
	 * @return void
	 */
	public function testRotateStoresOnlyTheChangedAndTheNewKey(): void {
		$service = $this->service();
		$this->store->save(
			schema: EmbedObjectStore::KEYS,
			object: ['kid' => 'old', 'algorithm' => 'RS256', 'status' => JwtSigningService::STATUS_REVOKED, 'privateKeyEncrypted' => '']
		);
		$active = $service->keysWithActive();
		$this->assertCount(2, $active);
		$this->encrypted = [];

		$rotated = $service->rotate(algorithm: JwtSigningService::ES256);

		$this->assertCount(3, $rotated);
		$this->assertSame($active[0], $rotated[0]);
		$this->assertSame(JwtSigningService::STATUS_RETIRING, $rotated[1]['status']);
		$this->assertSame($active[1]['id'], $rotated[1]['id']);
		$this->assertSame('2026-05-22T14:30:00Z', $rotated[1]['retiredAt']);
		$this->assertSame(JwtSigningService::STATUS_ACTIVE, $rotated[2]['status']);
		$this->assertSame(JwtSigningService::ES256, $rotated[2]['algorithm']);
		$this->assertNotSame('', $rotated[2]['id']);
		$this->assertCount(2, $this->encrypted, 'Only the retiring and the new key are stored.');

		$statuses = array_map(static fn (array $key): string => (string)$key['status'], $service->keys());
		sort($statuses);
		$this->assertSame(['active', 'retiring', 'revoked'], $statuses);
	}//end testRotateStoresOnlyTheChangedAndTheNewKey()

	/**
	 * An empty or undecryptable private key reads as '', and such an active
	 * key does not count: a usable one is generated.
	 *
	 * @return void
	 */
	public function testAPrivateKeyThatCannotBeDecryptedReadsAsEmpty(): void {
		$service = $this->service();
		$this->store->save(
			schema: EmbedObjectStore::KEYS,
			object: ['kid' => 'a', 'algorithm' => 'RS256', 'status' => 'active', 'privateKeyEncrypted' => 'tampered']
		);
		$this->store->save(
			schema: EmbedObjectStore::KEYS,
			object: ['kid' => 'b', 'algorithm' => 'RS256', 'status' => 'retiring', 'privateKeyEncrypted' => '']
		);

		$keys = $service->keys();
		$this->assertSame(['', ''], array_column($keys, 'privateKeyPem'));

		$withActive = $service->keysWithActive();
		$this->assertCount(3, $withActive);
		$this->assertStringContainsString('PRIVATE KEY', (string)$withActive[2]['privateKeyPem']);
	}//end testAPrivateKeyThatCannotBeDecryptedReadsAsEmpty()

	/**
	 * A key record with an id keeps it in its stored object; an empty id is
	 * left out, so the register assigns one.
	 *
	 * @return void
	 */
	public function testAStoredKeyKeepsANonEmptyIdOnly(): void {
		$record = ['id' => 'k-1', 'kid' => 'a', 'algorithm' => 'RS256', 'status' => 'active', 'privateKeyPem' => 'secret'];

		$object = SigningKey::toObject(record: $record, privateKeyEncrypted: 'cipher');

		$this->assertSame('k-1', $object['id']);
		$this->assertSame('cipher', $object['privateKeyEncrypted']);
		$this->assertArrayNotHasKey('privateKeyPem', $object);
		$this->assertSame('k-1', SigningKey::toRecord(object: $object, privateKeyPem: 'secret')['id']);
		$this->assertArrayNotHasKey('id', SigningKey::toObject(record: ['id' => ''] + $record, privateKeyEncrypted: 'cipher'));
	}//end testAStoredKeyKeepsANonEmptyIdOnly()
}//end class
