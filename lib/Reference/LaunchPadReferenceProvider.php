<?php

/**
 * LaunchPadReferenceProvider
 *
 * Turns a Launchpad dashboard link into a Nextcloud reference card and
 * gives Launchpad an entry in the Smart Picker.
 *
 * @category  Reference
 * @package   OCA\LaunchPad\Reference
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2027 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Reference;

use OCA\LaunchPad\AppInfo\Application;
use OCP\Collaboration\Reference\ADiscoverableReferenceProvider;
use OCP\Collaboration\Reference\IPublicReferenceProvider;
use OCP\Collaboration\Reference\IReference;
use OCP\Collaboration\Reference\ISearchableReferenceProvider;
use OCP\IUserSession;
use OCP\L10N\IFactory;

/**
 * Launchpad's own reference provider; it does not depend on OpenRegister.
 * A dashboard the viewer may not see and one that does not exist resolve
 * to the same "No access" card. Cards are cached per viewer (per share
 * token in public) under one prefix per dashboard.
 *
 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
 */
class LaunchPadReferenceProvider extends ADiscoverableReferenceProvider implements ISearchableReferenceProvider, IPublicReferenceProvider {
	/**
	 * Smart Picker entry id.
	 *
	 * @var string
	 */
	public const PROVIDER_ID = 'launchpad-dashboards';

	/**
	 * Constructor.
	 *
	 * @param DashboardLinkParser      $links       Reads the dashboard a link names.
	 * @param DashboardReferenceAccess $access      Reads the dashboard and checks access.
	 * @param DashboardReferenceCards  $cards       Builds the cards.
	 * @param IUserSession             $userSession The signed-in viewer.
	 * @param IFactory                 $l10nFactory Launchpad's translations.
	 */
	public function __construct(
		private readonly DashboardLinkParser $links,
		private readonly DashboardReferenceAccess $access,
		private readonly DashboardReferenceCards $cards,
		private readonly IUserSession $userSession,
		private readonly IFactory $l10nFactory,
	) {
	}//end __construct()

	/**
	 * The Smart Picker entry id.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-004-the-smart-picker-offers-launchpad-dashboards
	 */
	#[\Override]
	public function getId(): string {
		return self::PROVIDER_ID;
	}//end getId()

	/**
	 * The Smart Picker entry title.
	 *
	 * @return string The title.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-004-the-smart-picker-offers-launchpad-dashboards
	 */
	#[\Override]
	public function getTitle(): string {
		return $this->l10nFactory->get(app: Application::APP_ID)->t('Launchpad');
	}//end getTitle()

	/**
	 * The Smart Picker entry order.
	 *
	 * @return int The order.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-004-the-smart-picker-offers-launchpad-dashboards
	 */
	#[\Override]
	public function getOrder(): int {
		return 50;
	}//end getOrder()

	/**
	 * The Smart Picker entry icon.
	 *
	 * @return string The absolute icon URL.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-004-the-smart-picker-offers-launchpad-dashboards
	 */
	#[\Override]
	public function getIconUrl(): string {
		return $this->cards->iconUrl();
	}//end getIconUrl()

	/**
	 * The unified search provider the Smart Picker searches: Launchpad's
	 * own, which lists only dashboards visible to the user.
	 *
	 * @return string[] The search provider ids.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-004-the-smart-picker-offers-launchpad-dashboards
	 */
	#[\Override]
	public function getSupportedSearchProviderIds(): array {
		return [Application::APP_ID];
	}//end getSupportedSearchProviderIds()

	/**
	 * Whether the text is a dashboard link on this instance.
	 *
	 * @param string $referenceText The link.
	 *
	 * @return bool True when this provider resolves it.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	#[\Override]
	public function matchReference(string $referenceText): bool {
		return $this->links->keyOf(link: $referenceText) !== null;
	}//end matchReference()

	/**
	 * The dashboard's card for the signed-in viewer, or "No access".
	 *
	 * @param string $referenceText The link.
	 *
	 * @return IReference|null The card, null when the link is not ours.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	#[\Override]
	public function resolveReference(string $referenceText): ?IReference {
		$key = $this->links->keyOf(link: $referenceText);
		if ($key === null) {
			return null;
		}

		$dashboard = $this->access->findReadable(key: $key, userId: $this->userSession->getUser()?->getUID());
		if ($dashboard === null) {
			return $this->cards->noAccess(link: $referenceText);
		}

		return $this->cards->card(link: $referenceText, dashboard: $dashboard, public: false);
	}//end resolveReference()

	/**
	 * The dashboard's card for an anonymous reader when it has a public
	 * link without a password, or "No access".
	 *
	 * @param string $referenceText The link.
	 * @param string $sharingToken  The token of the share the reader is on.
	 *
	 * @return IReference|null The card, null when the link is not ours.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The token keys the cache, not the answer.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-003-public-pages-resolve-only-public-dashboards
	 */
	#[\Override]
	public function resolveReferencePublic(string $referenceText, string $sharingToken): ?IReference {
		$key = $this->links->keyOf(link: $referenceText);
		if ($key === null) {
			return null;
		}

		$dashboard = $this->access->findPublic(key: $key);
		if ($dashboard === null) {
			return $this->cards->noAccess(link: $referenceText);
		}

		return $this->cards->card(link: $referenceText, dashboard: $dashboard, public: true);
	}//end resolveReferencePublic()

	/**
	 * One prefix per dashboard, so a save drops every viewer's card.
	 *
	 * @param string $referenceId The link.
	 *
	 * @return string The cache prefix.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
	 */
	#[\Override]
	public function getCachePrefix(string $referenceId): string {
		return DashboardReferenceCache::CACHE_PREFIX . ($this->links->keyOf(link: $referenceId) ?? '');
	}//end getCachePrefix()

	/**
	 * The viewer's user id: access differs per viewer.
	 *
	 * @param string $referenceId The link.
	 *
	 * @return string|null The cache key.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The key depends on the viewer only.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
	 */
	#[\Override]
	public function getCacheKey(string $referenceId): ?string {
		return $this->userSession->getUser()?->getUID() ?? '';
	}//end getCacheKey()

	/**
	 * The share token: anonymous readers of one share see the same card.
	 *
	 * @param string $referenceId  The link.
	 * @param string $sharingToken The share token.
	 *
	 * @return string|null The cache key.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The key depends on the token only.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-003-public-pages-resolve-only-public-dashboards
	 */
	#[\Override]
	public function getCacheKeyPublic(string $referenceId, string $sharingToken): ?string {
		return $sharingToken;
	}//end getCacheKeyPublic()
}//end class
