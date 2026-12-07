<?php

/**
 * PlacementPayloadHydrator
 *
 * Builds a WidgetPlacement from the array a placement is exported as — the
 * shape `WidgetPlacement::jsonSerialize()` writes into a
 * `launchpad-export-v1` archive. Every path that reads such an archive back
 * goes through here: the dashboard importer (`ImportService`, which the
 * store's install path also uses) and the bundled showcase installer
 * (`DemoShowcasesService`).
 *
 * WHY ONE BUILDER. Each of those paths used to carry its own copy, and each
 * copy kept a different subset of the fields export writes. The importer kept
 * the grid, the style and the title and dropped the rest, so a dashboard that
 * went out through export and came back through import lost every widget's
 * configuration (`content`) and every tile's identity (`tileType` and its
 * fields). The showcase installer dropped `content` too, until launchpad#606.
 * Two copies drifted; one cannot.
 *
 * WHAT IS DELIBERATELY NOT CARRIED. Fields that point at THIS instance or at a
 * workflow on it rather than describing the widget: `id`, `dashboardId`,
 * `templatePlacementId` (the id of another placement row), `isCompulsory`
 * (an admin push, not part of a dashboard's layout; the one exception is an
 * admin TEMPLATE, where the flag is the definition itself), the mandatory-read
 * `acknowledgement*` fields and `announcementKey`. A fresh placement gets
 * fresh timestamps.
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
 * @spec openspec/specs/dashboard-export-import/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTime;
use OCA\LaunchPad\Db\WidgetPlacement;

/**
 * Build a placement entity from its exported array form.
 */
class PlacementPayloadHydrator {
	/**
	 * Tile fields, copied as strings when present.
	 *
	 * Mirrors the block `WidgetPlacement::jsonSerialize()` emits when a
	 * placement is a tile.
	 *
	 * @var array<int, string>
	 */
	private const TILE_FIELDS = [
		'tileIcon',
		'tileIconType',
		'tileBackgroundColor',
		'tileTextColor',
		'tileLinkType',
		'tileLinkValue',
	];

	/**
	 * Build an unsaved placement on a dashboard from an exported payload.
	 *
	 * @param int                  $dashboardId The dashboard the placement joins.
	 * @param array<string, mixed> $payload     One entry of an exported dashboard's
	 *                                          `widgets` array.
	 * @param bool                 $asTemplate  True when the dashboard is an admin
	 *                                          template. Only then is `isCompulsory`
	 *                                          carried: on a template the flag is part
	 *                                          of the definition every copy is made
	 *                                          from, anywhere else it is one admin's
	 *                                          push on one instance (REQ-EXIM-012).
	 *
	 * @return WidgetPlacement The placement, not yet persisted.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 *      One fact about the dashboard decides one field; a second builder
	 *      for templates is the drift this class exists to end.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md
	 * @spec openspec/specs/dashboard-export-import/spec.md#req-exim-012
	 */
	public function hydrate(int $dashboardId, array $payload, bool $asTemplate = false): WidgetPlacement {
		$placement = new WidgetPlacement();
		$now = (new DateTime())->format(format: 'Y-m-d H:i:s');

		// Entity setters resolve through __call, which reads $args[0]; named
		// arguments would break that forwarding.
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$placement->setDashboardId($dashboardId);
		$this->applyLayout(placement: $placement, payload: $payload);
		$placement->setCreatedAt($now);
		$placement->setUpdatedAt($now);

		if ($asTemplate === true) {
			$placement->setIsCompulsory((int)($payload['isCompulsory'] ?? 0));
		}

		if (isset($payload['customTitle']) === true) {
			$placement->setColumnText(field: 'customTitle', value: self::text(value: $payload['customTitle']));
		}

		if (isset($payload['customIcon']) === true) {
			$placement->setCustomIcon((string)$payload['customIcon']);
		}

		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->applyTile(placement: $placement, payload: $payload);
		$this->applyBlobs(placement: $placement, payload: $payload);
		// REQ-APPTILE-006: an app tile in an import file arrives as an App or link tile.
		(new TileModeNode())->convertPlacement(placement: $placement);

		return $placement;
	}//end hydrate()

	/**
	 * Copy the widget id, grid position and size, visibility, title flag and
	 * sort order from a payload, with the defaults of a new placement.
	 *
	 * @param WidgetPlacement      $placement The placement being hydrated.
	 * @param array<string, mixed> $payload   The placement payload.
	 *
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
	 */
	private function applyLayout(WidgetPlacement $placement, array $payload): void {
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$placement->setWidgetId((string)($payload['widgetId'] ?? ''));
		$placement->setGridX((int)($payload['gridX'] ?? 0));
		$placement->setGridY((int)($payload['gridY'] ?? 0));
		$placement->setGridWidth((int)($payload['gridWidth'] ?? 4));
		$placement->setGridHeight((int)($payload['gridHeight'] ?? 4));
		$placement->setIsVisible((int)($payload['isVisible'] ?? 1));
		$placement->setShowTitle((int)($payload['showTitle'] ?? 1));
		$placement->setSortOrder((int)($payload['sortOrder'] ?? 0));
		// How the visibility rules combine (REQ-VIS-014); anything but `all` is `any`.
		$ruleMatch = WidgetPlacement::RULE_MATCH_ANY;
		if (($payload['ruleMatch'] ?? null) === WidgetPlacement::RULE_MATCH_ALL) {
			$ruleMatch = WidgetPlacement::RULE_MATCH_ALL;
		}

		$placement->setRuleMatch($ruleMatch);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
	}//end applyLayout()

	/**
	 * Copy a tile's type and fields, when the payload is a tile.
	 *
	 * @param WidgetPlacement      $placement The placement being built.
	 * @param array<string, mixed> $payload   The exported payload.
	 *
	 * @return void
	 */
	private function applyTile(WidgetPlacement $placement, array $payload): void {
		if (isset($payload['tileType']) === false) {
			return;
		}

		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$placement->setTileType((string)$payload['tileType']);
		// A tile always gets a title, empty if the payload has none.
		$placement->setColumnText(field: 'tileTitle', value: self::text(value: ($payload['tileTitle'] ?? '')));
		foreach (self::TILE_FIELDS as $field) {
			if (isset($payload[$field]) === true) {
				$placement->{'set' . ucfirst($field)}((string)$payload[$field]);
			}
		}

		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
	}//end applyTile()

	/**
	 * Copy the two JSON blobs: `styleConfig` and `content`.
	 *
	 * A registry widget's configuration lives in `content`: which register an
	 * object-list reads, which Nextcloud widget an nc-widget proxies, what a
	 * text widget says. Without it the placement lands and renders as an
	 * unconfigured widget, which nothing on the way in can notice. Export
	 * writes an empty blob as `{}`, which decodes to `[]`; that carries
	 * nothing, so the column is left NULL rather than set to `[]`.
	 *
	 * @param WidgetPlacement      $placement The placement being built.
	 * @param array<string, mixed> $payload   The exported payload.
	 *
	 * @return void
	 */
	private function applyBlobs(WidgetPlacement $placement, array $payload): void {
		if (isset($payload['styleConfig']) === true && is_array($payload['styleConfig']) === true) {
			$placement->setStyleConfigArray(config: $payload['styleConfig']);
		}

		if (isset($payload['content']) === true
			&& is_array($payload['content']) === true
			&& $payload['content'] !== []
		) {
			$placement->setContentArray(content: $payload['content']);
		}
	}//end applyBlobs()

	/**
	 * Give a placement the read receipt its payload asks for.
	 *
	 * Not part of `hydrate()`: an import file must not push a mandatory read
	 * onto an instance. The bundled demo data (seed and showcases) is shipped
	 * with the app, so it may carry one. A relative deadline (`+4 days`)
	 * resolves against the run time.
	 *
	 * @param WidgetPlacement      $placement The hydrated placement.
	 * @param array<string, mixed> $payload   The placement payload.
	 *
	 * @return WidgetPlacement The same placement.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-003-install-showcase-endpoint
	 */
	public function applyAcknowledgement(WidgetPlacement $placement, array $payload): WidgetPlacement {
		if ((int)($payload['requiresAcknowledgement'] ?? 0) !== 1) {
			return $placement;
		}

		$deadline = (string)($payload['acknowledgementDeadline'] ?? '');
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$placement->setRequiresAcknowledgement(1);
		$placement->setColumnText(field: 'acknowledgementPrompt', value: self::text(value: ($payload['acknowledgementPrompt'] ?? '')));
		if ($deadline !== '') {
			$placement->setAcknowledgementDeadline((new DateTime($deadline))->format(format: 'Y-m-d H:i:s'));
		}

		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		return $placement;
	}//end applyAcknowledgement()

	/**
	 * A column text as sent: a language map stays a map, anything else a string.
	 *
	 * @param mixed $value The payload value.
	 *
	 * @return string|array<string, mixed> The text.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-a-widget-text-is-stored-per-language-in-the-one-tree-req-wtl-001
	 */
	private static function text(mixed $value): string|array {
		if (is_array($value) === true) {
			return $value;
		}

		return (string)$value;
	}//end text()
}//end class
