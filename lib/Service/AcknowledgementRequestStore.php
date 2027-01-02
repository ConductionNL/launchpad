<?php

/**
 * Writes the audience of a mandatory-read announcement version as an object of the launchpad register.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/acknowledgements-report-template/proposal.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use Closure;
use DateTimeImmutable;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * The register side of the acknowledgement requests: one object per announcement key and content version.
 *
 * The object holds the resolved audience, so the report template can count who has not confirmed yet.
 */
class AcknowledgementRequestStore {

	public const REGISTER = 'launchpad';

	public const SCHEMA = 'acknowledgement_request';

	private const SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

	private const VALUE_NS = 'OCA\\OpenRegister\\Kernel\\Contracts\\Value\\';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container      Resolves OpenRegister's object service when it is installed.
	 * @param Closure|null       $optionsFactory Builds the save options from the object's uuid; null uses OpenRegister's own.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ?Closure $optionsFactory=null,
	) {
	}//end __construct()

	/**
	 * The request object for one announcement version: the same key and version always give the same id.
	 *
	 * @param AcknowledgementRequestDraft $draft      Who must confirm which version, and by when.
	 * @param string                      $resolvedAt When the audience was resolved (ISO 8601).
	 *
	 * @return array{uuid: string, object: array<string, mixed>}
	 *
	 * @spec openspec/changes/acknowledgements-report-template/specs/dashboard-acknowledgements/spec.md#req-ack-014
	 */
	public static function requestOf(AcknowledgementRequestDraft $draft, string $resolvedAt): array {
		$object = [
			'announcementKey' => $draft->announcementKey,
			'contentVersion'  => $draft->contentVersion,
			'audience'        => array_values(array: $draft->audience),
			'resolvedAt'      => $resolvedAt,
		];
		$deadline = self::deadlineOf(deadline: $draft->deadline);
		if ($deadline !== null) {
			$object['deadline'] = $deadline;
		}

		return ['uuid' => self::uuidOf(key: $draft->announcementKey, version: $draft->contentVersion), 'object' => $object];
	}//end requestOf()

	/**
	 * A stored deadline ('Y-m-d', 'Y-m-d H:i:s' or ISO 8601) as the ISO 8601 date-time the register schema requires.
	 *
	 * @param string|null $deadline The stored value.
	 *
	 * @return string|null The ISO 8601 value, or null when there is no readable deadline.
	 *
	 * @spec openspec/changes/acknowledgements-report-template/specs/dashboard-acknowledgements/spec.md#req-ack-014
	 */
	private static function deadlineOf(?string $deadline): ?string {
		if ($deadline === null || $deadline === '') {
			return null;
		}

		try {
			return (new DateTimeImmutable($deadline))->format(DATE_ATOM);
		} catch (Throwable) {
			return null;
		}
	}//end deadlineOf()

	/**
	 * The fixed object id of one announcement version, so a second resolve updates the same object.
	 *
	 * @param string $key     The announcement identity.
	 * @param int    $version The version of the announcement's text.
	 *
	 * @return string The uuid.
	 */
	private static function uuidOf(string $key, int $version): string {
		$hash = md5(string: 'launchpad:acknowledgement-request:' . $key . ':' . $version);

		return sprintf(
			'%s-%s-%s-%s-%s',
			substr(string: $hash, offset: 0, length: 8),
			substr(string: $hash, offset: 8, length: 4),
			substr(string: $hash, offset: 12, length: 4),
			substr(string: $hash, offset: 16, length: 4),
			substr(string: $hash, offset: 20, length: 12)
		);
	}//end uuidOf()

	/**
	 * Create or update the request of one announcement version, as a system write.
	 *
	 * @param string              $uuid   The object's id from {@see self::requestOf()}.
	 * @param array<string,mixed> $object The request object.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When OpenRegister is missing or the save fails.
	 *
	 * @spec openspec/changes/acknowledgements-report-template/specs/dashboard-acknowledgements/spec.md#req-ack-014
	 */
	public function save(string $uuid, array $object): void {
		try {
			$service = $this->container->get(self::SERVICE);
		} catch (Throwable $failure) {
			throw new RuntimeException(message: 'Acknowledgement requests need OpenRegister, which is not available.', previous: $failure);
		}

		try {
			$service->saveObject(object: $object, options: $this->options(uuid: $uuid), _rbac: false, _multitenancy: false);
		} catch (Throwable $failure) {
			throw new RuntimeException(message: 'An acknowledgement request could not be saved.', previous: $failure);
		}
	}//end save()

	/**
	 * The save options that name the register, the schema and the object to update.
	 *
	 * @param string $uuid The object's id.
	 *
	 * @return object
	 */
	private function options(string $uuid): object {
		if ($this->optionsFactory !== null) {
			return ($this->optionsFactory)($uuid);
		}

		$targetClass  = self::VALUE_NS . 'ObjectFindTarget';
		$optionsClass = self::VALUE_NS . 'ObjectSaveOptions';
		$target       = new $targetClass(register: self::REGISTER, schema: self::SCHEMA);

		return new $optionsClass(target: $target, uuid: $uuid);
	}//end options()
}//end class
