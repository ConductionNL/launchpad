<?php

/**
 * DashboardLinkParser
 *
 * Reads the dashboard a Launchpad link on this instance points at.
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

use OCP\IURLGenerator;

/**
 * Matches the two addresses of a dashboard: the workspace hash
 * `/apps/launchpad/#dashboard/<uuid>` (optionally `;widget=<id>`) and the
 * manifest route `/apps/launchpad/dashboards/<id>`, each with or without
 * `/index.php`.
 *
 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
 */
class DashboardLinkParser {
	/**
	 * The path after the instance root; `hash` or `path` names the dashboard.
	 *
	 * @var string
	 */
	private const PATTERN = '~^(?:index\.php/)?apps/launchpad'
		. '(?:/?#dashboard/(?<hash>[A-Za-z0-9-]{1,64})(?:;widget=\d+)?|/dashboards/(?<path>[A-Za-z0-9-]{1,64}))/?$~';

	/**
	 * Constructor.
	 *
	 * @param IURLGenerator $urlGenerator Gives the instance's absolute root.
	 */
	public function __construct(
		private readonly IURLGenerator $urlGenerator,
	) {
	}//end __construct()

	/**
	 * The dashboard uuid or numeric id a link names, or null when the link
	 * is not a Launchpad dashboard link on this instance.
	 *
	 * @param string $link The pasted or picked link.
	 *
	 * @return string|null The dashboard key.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	public function keyOf(string $link): ?string {
		$root = rtrim(string: $this->urlGenerator->getAbsoluteURL(url: '/'), characters: '/') . '/';
		if (str_starts_with(haystack: $link, needle: $root) === false) {
			return null;
		}

		$matches = [];
		if (preg_match(pattern: self::PATTERN, subject: substr(string: $link, offset: strlen(string: $root)), matches: $matches) !== 1) {
			return null;
		}

		// Exactly one group matched; `path` is empty or absent for a hash link.
		return $matches['hash'] . ($matches['path'] ?? '');
	}//end keyOf()
}//end class
