<?php

/**
 * EmbedObjectStore unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/embedded-analytics/tasks.md#task-2
 */

declare(strict_types=1);

namespace Unit\Service\Embed;

use OCA\LaunchPad\Service\Embed\EmbedObjectStore;
use OCA\LaunchPad\Service\Embed\EmbedSubjectCache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Unit\Service\Embed\Support\InMemoryDistributedCache;
use Unit\Service\Embed\Support\InMemoryObjectService;

require_once __DIR__ . '/../../../Stubs/OpenRegisterStubs.php';
require_once __DIR__ . '/Support/InMemoryDistributedCache.php';

#[CoversClass(EmbedObjectStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Service\Embed\EmbedSubjectCache::class)]
class EmbedObjectStoreTest extends TestCase {

	use InMemoryDistributedCache;

	private InMemoryObjectService $objects;

	/**
	 * A store over the in-memory object service.
	 *
	 * @return EmbedObjectStore
	 */
	private function store(?EmbedSubjectCache $subjects=null): EmbedObjectStore {
		$this->objects = new InMemoryObjectService();
		$container     = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\\OpenRegister\\Service\\ObjectService')->willReturn($this->objects);

		return new EmbedObjectStore($container, $subjects);
	}//end store()

	/**
	 * A token save or delete drops the kept embed subjects (also when the write
	 * fails); a write to another schema keeps them.
	 *
	 * @spec openspec/changes/embed-subjects-read-once/specs/dashboards/spec.md#requirement-req-pub-002a-the-embed-subjects-are-read-once-not-per-page-render
	 *
	 * @return void
	 */
	public function testATokenWriteDropsTheKeptSubjects(): void {
		$subjects = new EmbedSubjectCache(cacheFactory: $this->inMemoryCacheFactory());
		$store    = $this->store(subjects: $subjects);
		$kept     = [['subject' => ['type' => 'dashboard', 'id' => 'mijn-week']]];

		$subjects->keep(tokens: $kept);
		$store->save(schema: 'tenant_theme', object: ['name' => 'Zeist']);
		$this->assertSame(expected: ['mijn-week'], actual: $subjects->read());

		$token = $store->save(schema: 'embed_token', object: ['name' => 'Website']);
		$this->assertNull(actual: $subjects->read());

		$subjects->keep(tokens: $kept);
		$this->assertTrue(condition: $store->delete(schema: 'embed_token', id: (string)$token['id']));
		$this->assertNull(actual: $subjects->read());

		$subjects->keep(tokens: $kept);
		$this->objects->failSaves = true;
		try {
			$store->save(schema: 'embed_token', object: []);
			$this->fail(message: 'expected a refusal');
		} catch (RuntimeException) {
			$this->assertNull(actual: $subjects->read());
		}
	}//end testATokenWriteDropsTheKeptSubjects()

	/**
	 * A save without id creates, a save with the id updates; both as the system,
	 * in the launchpad register and the named schema.
	 *
	 * @return void
	 */
	public function testSaveCreatesThenUpdatesInTheLaunchpadRegister(): void {
		$store   = $this->store();
		$created = $store->save(schema: 'embed_token', object: ['name' => 'Zeist']);
		$updated = $store->save(schema: 'embed_token', object: ['id' => $created['id'], 'name' => 'Zeist WOO']);

		$this->assertSame(['name' => 'Zeist', 'id' => 'obj-1'], $created);
		$this->assertSame(['name' => 'Zeist WOO', 'id' => 'obj-1'], $updated);
		$this->assertSame(['launchpad/embed_token' => ['obj-1' => ['name' => 'Zeist WOO']]], $this->objects->objects);
		$this->assertSame(['save launchpad/embed_token system', 'save launchpad/embed_token system'], $this->objects->calls);
	}//end testSaveCreatesThenUpdatesInTheLaunchpadRegister()

	/**
	 * Find returns the object with its id; an unknown or empty id is null.
	 *
	 * @return void
	 */
	public function testFindReturnsTheObjectOrNull(): void {
		$store = $this->store();
		$store->save(schema: 'tenant_theme', object: ['name' => 'Zeist']);

		$this->assertSame(['name' => 'Zeist', 'id' => 'obj-1'], $store->find(schema: 'tenant_theme', id: 'obj-1'));
		$this->assertNull($store->find(schema: 'tenant_theme', id: 'obj-9'));
		$this->assertNull($store->find(schema: 'tenant_theme', id: ''));
		$this->assertNull($store->find(schema: 'embed_token', id: 'obj-1'));
		$this->assertSame(
			['save launchpad/tenant_theme system', 'search launchpad/tenant_theme', 'search launchpad/tenant_theme', 'search launchpad/embed_token'],
			$this->objects->calls
		);
	}//end testFindReturnsTheObjectOrNull()

	/**
	 * findBy unwraps the result page and keeps only the matching objects.
	 *
	 * @return void
	 */
	public function testFindByFiltersAndUnwrapsResults(): void {
		$store = $this->store();
		$store->save(schema: 'signing_key', object: ['status' => 'active']);
		$store->save(schema: 'signing_key', object: ['status' => 'retiring']);

		$this->assertSame([['status' => 'retiring', 'id' => 'obj-2']], $store->findBy(schema: 'signing_key', filters: ['status' => 'retiring']));
		$this->assertCount(2, $store->findBy(schema: 'signing_key'));
	}//end testFindByFiltersAndUnwrapsResults()

	/**
	 * Delete removes the object as the system and says whether there was one;
	 * an unknown id deletes nothing.
	 *
	 * @return void
	 */
	public function testDeleteRemovesTheObjectAsTheSystem(): void {
		$store = $this->store();
		$store->save(schema: 'tenant_theme', object: ['name' => 'Zeist']);

		$this->assertFalse($store->delete(schema: 'tenant_theme', id: 'obj-9'));
		$this->assertTrue($store->delete(schema: 'tenant_theme', id: 'obj-1'));
		$this->assertSame([], $this->objects->objects['launchpad/tenant_theme']);
		$this->assertSame(
			['save launchpad/tenant_theme system', 'search launchpad/tenant_theme', 'search launchpad/tenant_theme', 'delete launchpad/tenant_theme system'],
			$this->objects->calls
		);
		$this->assertNull($store->find(schema: 'tenant_theme', id: 'obj-1'));
	}//end testDeleteRemovesTheObjectAsTheSystem()

	/**
	 * Deleting an object the caller already found removes it without searching for it again.
	 *
	 * @return void
	 */
	public function testDeleteFoundSkipsTheLookup(): void {
		$store = $this->store();
		$store->save(schema: 'tenant_theme', object: ['name' => 'Zeist']);

		$this->assertTrue($store->deleteFound(schema: 'tenant_theme', id: 'obj-1'));
		$this->assertSame([], $this->objects->objects['launchpad/tenant_theme']);
		$this->assertSame(
			['save launchpad/tenant_theme system', 'delete launchpad/tenant_theme system'],
			$this->objects->calls
		);
	}//end testDeleteFoundSkipsTheLookup()

	/**
	 * A failing save is reported with the schema; without OpenRegister every
	 * call says so.
	 *
	 * @return void
	 */
	public function testFailuresAreNamed(): void {
		$store = $this->store();
		$this->objects->failSaves = true;
		try {
			$store->save(schema: 'embed_usage_event', object: []);
			$this->fail('expected a refusal');
		} catch (RuntimeException $e) {
			$this->assertSame('The embed_usage_event object could not be saved.', $e->getMessage());
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no such service'));
		$this->expectExceptionMessage('Embeds need OpenRegister, which is not available.');
		(new EmbedObjectStore($container))->findBy(schema: 'embed_token');
	}//end testFailuresAreNamed()
	/**
	 * Against an OpenRegister whose slug search takes one RegisterSchemaSlugs
	 * target, findBy passes that target and still unwraps the page.
	 *
	 * @return void
	 */
	public function testFindBySpeaksTheTargetShapedSlugSearch(): void {
		$service = new class {
			/** @var list<array{string, string, array<string, mixed>}> */
			public array $calls = [];

			/**
			 * Pick the register.
			 *
			 * @param string $register The register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}

			/**
			 * Pick the schema.
			 *
			 * @param string $schema The schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				return $this;
			}

			/**
			 * The target-shaped slug search.
			 *
			 * @param \OCA\OpenRegister\Contract\RegisterSchemaSlugs $target        The register and schema.
			 * @param array<string, mixed>                       $filters       Field => value.
			 * @param bool                                       $_rbac         Apply RBAC.
			 * @param bool                                       $_multitenancy Apply multitenancy.
			 *
			 * @return array<string, mixed>
			 */
			public function searchObjectsBySlug(
				\OCA\OpenRegister\Contract\RegisterSchemaSlugs $target,
				array $filters=[],
				bool $_rbac=true,
				bool $_multitenancy=true
			): array {
				$this->calls[] = [$target->register, $target->schema, $filters];
				return ['results' => [['@self' => ['id' => 'tok-1'], 'name' => 'Website']]];
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($service);

		$rows = (new EmbedObjectStore($container))->findBy(schema: 'embed_token', filters: ['name' => 'Website']);

		$this->assertSame(expected: [['launchpad', 'embed_token', ['name' => 'Website']]], actual: $service->calls);
		$this->assertCount(expectedCount: 1, haystack: $rows);
	}//end testFindBySpeaksTheTargetShapedSlugSearch()

	/**
	 * A store over an object service whose answers the test sets.
	 *
	 * @param mixed      $found    What a lookup by uuid finds, or a Throwable it throws.
	 * @param mixed      $searched What the slug search answers.
	 * @param \Throwable|null $deleteFailure What deleteObject() throws.
	 *
	 * @return EmbedObjectStore
	 */
	private function storeAnswering(mixed $found, mixed $searched=[], ?\Throwable $deleteFailure=null): EmbedObjectStore {
		$service = new class ($found, $searched, $deleteFailure) {
			public function __construct(
				private readonly mixed $found,
				private readonly mixed $searched,
				private readonly ?\Throwable $deleteFailure,
			) {
			}

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				return $this;
			}

			public function searchObjectsBySlug(string $registerSlug, string $schemaSlug, array $filters=[], bool $_rbac=true, bool $_multitenancy=true): mixed {
				if (isset($filters['@self']['uuid']) === false) {
					return $this->searched;
				}

				if ($this->found instanceof \Throwable) {
					throw $this->found;
				}

				return ['results' => [$this->found]];
			}

			public function deleteObject(object $deletion, bool $_rbac=true, bool $_multitenancy=true): bool {
				if ($this->deleteFailure !== null) {
					throw $this->deleteFailure;
				}

				return true;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($service);

		return new EmbedObjectStore($container);
	}//end storeAnswering()

	/**
	 * A failing lookup reads as no object; a JSON-serialisable entity is
	 * unwrapped; an object without a usable id is no object.
	 *
	 * @return void
	 */
	public function testFindToleratesFailuresAndOddEntities(): void {
		$this->assertNull($this->storeAnswering(found: new RuntimeException('db down'))->find(schema: 'embed_token', id: 'tok-1'));

		$serialisable = new class implements \JsonSerializable {
			public function jsonSerialize(): array {
				return ['uuid' => 'tok-2', 'name' => 'Intranet'];
			}
		};
		$this->assertSame(
			expected: ['uuid' => 'tok-2', 'name' => 'Intranet', 'id' => 'tok-2'],
			actual: $this->storeAnswering(found: $serialisable)->find(schema: 'embed_token', id: 'tok-2')
		);
		$this->assertNull($this->storeAnswering(found: ['name' => 'no id'])->find(schema: 'embed_token', id: 'x'));
		$this->assertNull($this->storeAnswering(found: ['id' => 7])->find(schema: 'embed_token', id: '7'));
		$this->assertNull($this->storeAnswering(found: 'text')->find(schema: 'embed_token', id: 'x'));
	}//end testFindToleratesFailuresAndOddEntities()

	/**
	 * A slug search that answers no array finds nothing.
	 *
	 * @return void
	 */
	public function testFindByWithoutAResultPageIsEmpty(): void {
		$this->assertSame(expected: [], actual: $this->storeAnswering(found: null, searched: null)->findBy(schema: 'embed_token'));
	}//end testFindByWithoutAResultPageIsEmpty()

	/**
	 * A failing delete is reported with the schema and its cause.
	 *
	 * @return void
	 */
	public function testAFailedDeleteIsNamed(): void {
		$cause = new RuntimeException('locked');
		$store = $this->storeAnswering(found: ['id' => 'tok-1'], deleteFailure: $cause);

		try {
			$store->delete(schema: 'embed_token', id: 'tok-1');
			$this->fail(message: 'expected a refusal');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'The embed_token object could not be deleted.', actual: $e->getMessage());
			$this->assertSame(expected: $cause, actual: $e->getPrevious());
		}
	}//end testAFailedDeleteIsNamed()

	/**
	 * A container entry that is no object means OpenRegister is unavailable.
	 *
	 * @return void
	 */
	public function testANonObjectServiceIsUnavailable(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn('not a service');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Embeds need OpenRegister, which is not available.');

		(new EmbedObjectStore($container))->find(schema: 'embed_token', id: 'tok-1');
	}//end testANonObjectServiceIsUnavailable()
}//end class
