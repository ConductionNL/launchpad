<?php

/**
 * HideableSourceAnswers
 *
 * Which hideable sources (REQ-TMPL-022) of the dashboard the page carries are
 * certainly not on this instance, so the page can say so and the browser
 * sends no question for them.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/admin-templates/spec.md#requirement-req-tmpl-022c-the-page-answers-a-source-whose-register-does-not-exist
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldSources;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Answers "not here" for hideable sources whose register does not exist.
 *
 * Only a register that does not exist at all is answered: OpenRegister then
 * answers 404 to every reader, so the answer is the probe's answer. A
 * register that exists is left to the browser's question, because whether
 * that one answers 404 depends on the reader's rights and the schema.
 *
 * @spec openspec/specs/admin-templates/spec.md#requirement-req-tmpl-022c-the-page-answers-a-source-whose-register-does-not-exist
 */
class HideableSourceAnswers {
	/**
	 * OpenRegister's register mapper, by name, so nothing loads an
	 * OpenRegister class while OpenRegister is not installed.
	 *
	 * @var string
	 */
	private const REGISTER_MAPPER = 'OCA\\OpenRegister\\Db\\RegisterMapper';

	/**
	 * The widget types that can hide when their source is not here
	 * (mirrors HIDEABLE_TYPES in src/services/sourceAvailability.js).
	 *
	 * @var list<string>
	 */
	private const HIDEABLE_TYPES = ['object-list', 'stat', 'chart', 'gauge', 'object-table'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container Resolves OpenRegister's register mapper.
	 */
	public function __construct(
		private readonly ?ContainerInterface $container=null,
	) {
	}//end __construct()

	/**
	 * The `register/schema` keys of the hideable placements whose register
	 * does not exist, each answered `false`. Empty when there is none, when
	 * OpenRegister cannot be asked, or when a lookup fails another way.
	 *
	 * @param array $placements The serialised placements of the dashboard.
	 *
	 * @return array<string, false> The answers by source key.
	 *
	 * @spec openspec/specs/admin-templates/spec.md#requirement-req-tmpl-022c-the-page-answers-a-source-whose-register-does-not-exist
	 */
	public function absent(array $placements): array {
		$byRegister = [];
		foreach ($placements as $placement) {
			$source = self::sourceOf(placement: $placement);
			if ($source !== null) {
				$byRegister[$source[0]][] = $source[0] . '/' . $source[1];
			}
		}

		if ($byRegister === []) {
			return [];
		}

		$mapper = $this->mapper();
		if ($mapper === null) {
			return [];
		}

		$answers = [];
		foreach ($byRegister as $register => $keys) {
			if (self::registerExists(mapper: $mapper, register: (string) $register) === false) {
				foreach ($keys as $key) {
					$answers[$key] = false;
				}
			}
		}

		return $answers;
	}//end absent()

	/**
	 * The register and schema of a placement that hides when its source is
	 * not here, or null (mirrors hidesWhenUnavailable() and sourceKey()).
	 *
	 * @param mixed $placement A serialised placement.
	 *
	 * @return array{0: string, 1: string}|null The register and schema, or null.
	 *
	 * @spec openspec/specs/admin-templates/spec.md#requirement-req-tmpl-022c-the-page-answers-a-source-whose-register-does-not-exist
	 */
	public static function sourceOf(mixed $placement): ?array {
		if (is_array($placement) === false || in_array($placement['widgetId'] ?? null, self::HIDEABLE_TYPES, true) === false) {
			return null;
		}

		$content = $placement['content'] ?? null;
		if (is_array($content) === false || ($content['hideWhenUnavailable'] ?? null) !== true) {
			return null;
		}

		// The same key the calculated fields use: a list names its source at the top of its content, a number under `source`.
		// A chart names it under `dataSource`, a meter that sums segments under its first segment.
		$parts = explode('/', (new CalculatedFieldSources())->sourceKey(content: self::sourceContent(content: $content)));
		if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
			return null;
		}

		return [$parts[0], $parts[1]];
	}//end sourceOf()

	/**
	 * The content whose top or `source` names the register and schema:
	 * itself, a chart's `dataSource`, or a meter's first segment (mirrors
	 * sourceOf() in src/services/sourceAvailability.js).
	 *
	 * @param array $content The placement content.
	 *
	 * @return array The content to read the source key from.
	 */
	private static function sourceContent(array $content): array {
		if (empty($content['register']) === false || is_array($content['source'] ?? null) === true) {
			return $content;
		}

		if (is_array($content['dataSource'] ?? null) === true) {
			return $content['dataSource'];
		}

		$first = $content['segments'][0] ?? null;
		if (is_array($first) === true && is_array($first['source'] ?? null) === true) {
			return $first['source'];
		}

		return $content;
	}//end sourceContent()


	/**
	 * Whether a register exists, before any rights or organisation filter.
	 * Null when the lookup failed for another reason (then nothing is said).
	 *
	 * @param object $mapper   OpenRegister's register mapper.
	 * @param string $register The register's slug, uuid or id.
	 *
	 * @return bool|null True when it exists, false when it does not, null when unknown.
	 */
	private static function registerExists(object $mapper, string $register): ?bool {
		try {
			$mapper->find(id: $register, _rbac: false, _multitenancy: false);
		} catch (DoesNotExistException) {
			return false;
		} catch (Throwable) {
			return null;
		}

		return true;
	}//end registerExists()

	/**
	 * OpenRegister's register mapper, or null without OpenRegister.
	 *
	 * @return object|null The mapper.
	 */
	private function mapper(): ?object {
		if ($this->container === null) {
			return null;
		}

		try {
			$mapper = $this->container->get(self::REGISTER_MAPPER);
		} catch (Throwable) {
			return null;
		}

		if (is_object($mapper) === false || method_exists($mapper, 'find') === false) {
			return null;
		}

		return $mapper;
	}//end mapper()
}//end class
