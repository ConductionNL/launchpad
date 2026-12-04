<?php

/**
 * EmbedSubjectCache
 *
 * The dashboards an embed token names, kept in the distributed cache so a page
 * render does not read every token through OpenRegister to ask whether its
 * board is embedded (publication-is-a-version REQ-PUB-002).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service\Embed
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

namespace OCA\LaunchPad\Service\Embed;

use OCP\ICache;
use OCP\ICacheFactory;
use Throwable;

/**
 * The ids and uuids of the dashboards that embed tokens name as their subject.
 *
 * Dropped on every token write through EmbedObjectStore; a token written past
 * LaunchPad counts once the entry expires.
 *
 * @spec openspec/changes/embed-subjects-read-once/specs/dashboards/spec.md#requirement-req-pub-002a-the-embed-subjects-are-read-once-not-per-page-render
 */
class EmbedSubjectCache {

	/**
	 * The distributed cache prefix.
	 *
	 * @var string
	 */
	public const PREFIX = 'launchpad_embed';

	/**
	 * The cache key of the subject list.
	 *
	 * @var string
	 */
	public const KEY = 'dashboard_subjects';

	/**
	 * Seconds a read list is kept.
	 *
	 * @var integer
	 */
	public const TTL = 300;

	/**
	 * Constructor.
	 *
	 * @param ICacheFactory|null $cacheFactory The cache factory; without one nothing is kept.
	 */
	public function __construct(
		private readonly ?ICacheFactory $cacheFactory=null,
	) {
	}//end __construct()

	/**
	 * The kept subject list, or null when none is kept.
	 *
	 * @return list<string>|null
	 *
	 * @spec openspec/changes/embed-subjects-read-once/specs/dashboards/spec.md#requirement-req-pub-002a-the-embed-subjects-are-read-once-not-per-page-render
	 */
	public function read(): ?array {
		$cache = $this->cache();
		if ($cache === null) {
			return null;
		}

		$ids = $cache->get(self::KEY);
		if (is_array($ids) === false) {
			return null;
		}

		return array_values(array_map(static fn (mixed $id): string => (string)$id, $ids));
	}//end read()

	/**
	 * Keep the subject list of these tokens, and return it.
	 *
	 * @param list<array<string, mixed>> $tokens The token metadata (EmbedTokenService::listTokens).
	 *
	 * @return list<string> The ids and uuids of the dashboards the tokens name.
	 *
	 * @spec openspec/changes/embed-subjects-read-once/specs/dashboards/spec.md#requirement-req-pub-002a-the-embed-subjects-are-read-once-not-per-page-render
	 */
	public function keep(array $tokens): array {
		$ids = self::subjectsOf(tokens: $tokens);
		$this->cache()?->set(self::KEY, $ids, self::TTL);

		return $ids;
	}//end keep()

	/**
	 * Drop the kept list; the next read asks the token store again.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/embed-subjects-read-once/specs/dashboards/spec.md#requirement-req-pub-002a-the-embed-subjects-are-read-once-not-per-page-render
	 */
	public function forget(): void {
		$this->cache()?->remove(self::KEY);
	}//end forget()

	/**
	 * The ids and uuids of the dashboards the tokens name as their subject.
	 *
	 * @param list<array<string, mixed>> $tokens The token metadata.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/embed-subjects-read-once/specs/dashboards/spec.md#requirement-req-pub-002a-the-embed-subjects-are-read-once-not-per-page-render
	 */
	public static function subjectsOf(array $tokens): array {
		$ids = [];
		foreach ($tokens as $token) {
			$subject = $token['subject'] ?? [];
			if (is_array($subject) === true && ($subject['type'] ?? '') === 'dashboard' && (string)($subject['id'] ?? '') !== '') {
				$ids[(string)$subject['id']] = true;
			}
		}

		return array_map(static fn (int|string $id): string => (string)$id, array_keys($ids));
	}//end subjectsOf()

	/**
	 * The distributed cache, or null when there is none.
	 *
	 * @return ICache|null
	 */
	private function cache(): ?ICache {
		if ($this->cacheFactory === null) {
			return null;
		}

		try {
			return $this->cacheFactory->createDistributed(self::PREFIX);
		} catch (Throwable) {
			return null;
		}
	}//end cache()
}//end class
