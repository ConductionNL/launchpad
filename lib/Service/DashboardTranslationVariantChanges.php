<?php

/**
 * DashboardTranslationVariantChanges
 *
 * The update, delete, promote and legacy-variant methods of
 * DashboardTranslationService, kept in a trait so the service stays within the
 * public-method limit.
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
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTime;
use Exception;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardTranslation;
use OCA\LaunchPad\Db\DashboardTranslationMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use Throwable;

/**
 * Changes dashboard translation variants. Used by DashboardTranslationService,
 * which supplies the mapper, the config and the shared helpers.
 */
trait DashboardTranslationVariantChanges {

	/**
	 * Update an existing translation variant.
	 *
	 * Accepts a partial patch — only the keys present in `$patch` are
	 * touched. Supported keys: `name`, `description`, `widgetTreeJson`.
	 * Returns the updated entity. REQ-DASH-041.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 * @param string $languageCode The (raw) language code.
	 * @param array $patch The patch payload.
	 *
	 * @return DashboardTranslation The updated entity.
	 *
	 * @throws DoesNotExistException When no variant exists for the
	 *                               (uuid, language) pair.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	public function updateVariant(
		string $dashboardUuid,
		string $languageCode,
		array $patch,
	): DashboardTranslation {
		$translation = $this->requireVariant(
			dashboardUuid: $dashboardUuid,
			languageCode: $languageCode
		);

		if (array_key_exists(key: 'name', array: $patch) === true) {
			$translation->setName($patch['name']);
		}

		if (array_key_exists(key: 'description', array: $patch) === true) {
			$translation->setDescription($patch['description']);
		}

		if (array_key_exists(key: 'widgetTreeJson', array: $patch) === true) {
			$translation->setWidgetTreeJson($patch['widgetTreeJson']);
		}

		$translation->setUpdatedAt(
			(new DateTime())->format(format: 'Y-m-d H:i:s')
		);

		return $this->translationMapper->update(entity: $translation);
	}//end updateVariant()

	/**
	 * Delete a translation variant. Guards against deleting the only
	 * remaining variant or the primary variant. REQ-DASH-042.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 * @param string $languageCode The (raw) language code.
	 *
	 * @return void
	 *
	 * @throws DoesNotExistException When the variant does not exist.
	 * @throws Exception When the guard rejects the delete.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	public function deleteVariant(
		string $dashboardUuid,
		string $languageCode,
	): void {
		$translation = $this->requireVariant(
			dashboardUuid: $dashboardUuid,
			languageCode: $languageCode
		);

		$this->assertDeletable(translation: $translation, dashboardUuid: $dashboardUuid);

		$this->db->beginTransaction();
		try {
			$this->placementTexts?->removeForDashboard(
				dashboardUuid: $dashboardUuid,
				language: (string)$translation->getLanguageCode(),
				primary: (string)$this->translationMapper->findPrimaryByDashboardUuid(dashboardUuid: $dashboardUuid)?->getLanguageCode()
			);
			$this->translationMapper->delete(entity: $translation);
			$this->db->commit();
		} catch (Throwable $t) {
			$this->db->rollBack();
			throw $t;
		}
	}//end deleteVariant()

	/**
	 * Refuse to delete the last variant or the primary one.
	 *
	 * @param DashboardTranslation $translation  The variant to delete.
	 * @param string               $dashboardUuid The dashboard.
	 *
	 * @return void
	 *
	 * @throws Exception When it is the only variant or the primary.
	 */
	private function assertDeletable(DashboardTranslation $translation, string $dashboardUuid): void {
		// REQ-DASH-042: the only variant is also the primary; it is refused
		// as the only one.
		$count = $this->translationMapper->countByDashboardUuid(
			dashboardUuid: $dashboardUuid
		);
		if ($count <= 1) {
			throw new Exception(message: self::ERR_LAST_VARIANT);
		}

		if ((int)$translation->getIsPrimary() === 1) {
			throw new Exception(message: self::ERR_DELETE_PRIMARY);
		}
	}//end assertDeletable()

	/**
	 * Promote a non-primary variant to become the new primary,
	 * downgrading the current primary in the same DB transaction.
	 *
	 * Idempotent: promoting the existing primary is a no-op (returns the
	 * row untouched). REQ-DASH-043.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 * @param string $languageCode The (raw) language code.
	 *
	 * @return DashboardTranslation The promoted variant.
	 *
	 * @throws DoesNotExistException When the variant does not exist.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	public function promoteVariantToPrimary(
		string $dashboardUuid,
		string $languageCode,
	): DashboardTranslation {
		$translation = $this->requireVariant(
			dashboardUuid: $dashboardUuid,
			languageCode: $languageCode
		);

		if ((int)$translation->getIsPrimary() === 1) {
			return $translation;
		}

		$this->db->beginTransaction();
		try {
			$this->placementTexts?->pinForDashboard(
				dashboardUuid: $dashboardUuid,
				oldPrimary: (string)$this->translationMapper->findPrimaryByDashboardUuid(dashboardUuid: $dashboardUuid)?->getLanguageCode(),
				newPrimary: (string)$translation->getLanguageCode()
			);
			$updated = $this->makePrimary(translation: $translation, dashboardUuid: $dashboardUuid);
			$this->db->commit();
			return $updated;
		} catch (Throwable $t) {
			$this->db->rollBack();
			throw $t;
		}
	}//end promoteVariantToPrimary()

	/**
	 * Every language of a dashboard with how complete its widget texts are:
	 * `textsFilled` of `textsTotal`, the texts with a primary value (REQ-WTL-006).
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 *
	 * @return list<array<string, mixed>> The serialised rows with the counts.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-languages-tab-shows-how-complete-each-language-is-req-wtl-006
	 */
	public function listVariantsWithCompleteness(string $dashboardUuid): array {
		$variants = $this->listVariants(dashboardUuid: $dashboardUuid);
		$primary  = '';
		foreach ($variants as $variant) {
			if ((int)$variant->getIsPrimary() === 1) {
				$primary = (string)$variant->getLanguageCode();
			}
		}

		$rows = [];
		foreach ($variants as $variant) {
			$language = (string)$variant->getLanguageCode();
			$counts   = $this->placementTexts?->countForDashboard(dashboardUuid: $dashboardUuid, language: $language, primary: $primary)
				?? ['filled' => 0, 'total' => 0];
			$rows[]   = $variant->jsonSerialize() + ['textsFilled' => $counts['filled'], 'textsTotal' => $counts['total']];
		}

		return $rows;
	}//end listVariantsWithCompleteness()

	/**
	 * Clear the other primary rows of the dashboard and flag this one.
	 *
	 * @param DashboardTranslation $translation   The variant to promote.
	 * @param string               $dashboardUuid The dashboard UUID.
	 *
	 * @return DashboardTranslation The updated variant.
	 */
	private function makePrimary(DashboardTranslation $translation, string $dashboardUuid): DashboardTranslation {
		$this->translationMapper->clearPrimary(
			dashboardUuid: $dashboardUuid,
			exceptId: $translation->getId()
		);
		$translation->setIsPrimary(1);
		$translation->setUpdatedAt(
			(new DateTime())->format(format: 'Y-m-d H:i:s')
		);

		return $this->translationMapper->update(
			entity: $translation
		);
	}//end makePrimary()

	/**
	 * Cascade-delete every translation variant for a dashboard. Called
	 * from the dashboard delete path so the translation rows do not
	 * outlive their parent. REQ-DASH-044.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 *
	 * @return int The number of rows deleted.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	public function deleteAllForDashboard(string $dashboardUuid): int {
		return $this->translationMapper->deleteByDashboardUuid(
			dashboardUuid: $dashboardUuid
		);
	}//end deleteAllForDashboard()

	/**
	 * Backwards-compatibility helper for dashboards that have not yet
	 * had a primary variant seeded (legacy rows pre-dating REQ-DASH-038).
	 * Materialises an in-memory translation from the dashboard's own
	 * fields so the read endpoints can return a uniform envelope shape
	 * regardless of seed status. REQ-DASH-044.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return DashboardTranslation An in-memory variant (NOT persisted).
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	public function materialiseLegacyVariant(
		Dashboard $dashboard,
	): DashboardTranslation {
		$translation = new DashboardTranslation();
		$translation->setDashboardUuid((string)$dashboard->getUuid());
		$translation->setLanguageCode(
			$this->resolveOwnerLocale(userId: $dashboard->getUserId())
		);
		$translation->setName($dashboard->getName());
		$translation->setDescription($dashboard->getDescription());
		$translation->setWidgetTreeJson(null);
		$translation->setIsPrimary(1);
		return $translation;
	}//end materialiseLegacyVariant()

	/**
	 * Look up the dashboard owner's Nextcloud `core/lang` preference,
	 * normalise it to the canonical 2-char base code, and fall back to
	 * {@see DashboardTranslation::DEFAULT_LANGUAGE} when the user has
	 * no preference set or no owner is associated with the dashboard.
	 *
	 * @param string|null $userId The dashboard owner's user ID.
	 *
	 * @return string The normalised language code.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DashboardTranslationMapper::normaliseLanguageCode is a pure string function the mapper shares.
	 */
	private function resolveOwnerLocale(string|null $userId): string {
		if ($userId === null || $userId === '') {
			return DashboardTranslation::DEFAULT_LANGUAGE;
		}

		$raw = (string)$this->config->getUserValue(
			userId: $userId,
			appName: 'core',
			key: 'lang',
			default: ''
		);

		$normalised = DashboardTranslationMapper::normaliseLanguageCode(
			raw: $raw
		);
		if ($normalised === '') {
			return DashboardTranslation::DEFAULT_LANGUAGE;
		}

		return $normalised;
	}//end resolveOwnerLocale()

	/**
	 * Resolve the seed variant for a new translation row.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 * @param string|null $copyFromLanguage The optional source language;
	 *                                      `'primary'` ⇒ the primary
	 *                                      variant, `null` ⇒ no seed.
	 *
	 * @return DashboardTranslation|null The seed variant, or null when
	 *                                   no candidate exists.
	 */
	private function resolveSeed(
		string $dashboardUuid,
		string|null $copyFromLanguage,
	): DashboardTranslation|null {
		// A new language starts empty unless it names a language to copy its
		// name and description from (REQ-DASH-040, REQ-WTL-006).
		if ($copyFromLanguage === null || $copyFromLanguage === '') {
			return null;
		}

		if (strtolower($copyFromLanguage) === 'primary') {
			return $this->translationMapper->findPrimaryByDashboardUuid(
				dashboardUuid: $dashboardUuid
			);
		}

		return $this->translationMapper->findByDashboardUuidAndLanguage(
			dashboardUuid: $dashboardUuid,
			languageCode: $copyFromLanguage
		);
	}//end resolveSeed()

	/**
	 * Look up a single variant or throw `DoesNotExistException`.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 * @param string $languageCode The (raw) language code.
	 *
	 * @return DashboardTranslation The variant.
	 *
	 * @throws DoesNotExistException When the variant does not exist.
	 */
	private function requireVariant(
		string $dashboardUuid,
		string $languageCode,
	): DashboardTranslation {
		$variant = $this->translationMapper->findByDashboardUuidAndLanguage(
			dashboardUuid: $dashboardUuid,
			languageCode: $languageCode
		);
		if ($variant === null) {
			throw new DoesNotExistException(
				msg: 'Translation variant not found'
			);
		}

		return $variant;
	}//end requireVariant()
}//end trait
