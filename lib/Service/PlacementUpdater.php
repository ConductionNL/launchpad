<?php

/**
 * PlacementUpdater
 *
 * Service for applying grid and display updates to widget placements.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Exception\InvalidWidgetContentException;
use OCA\LaunchPad\Support\WidgetTexts;

/**
 * Service for applying grid and display updates to widget placements.
 *
 * @spec openspec/specs/widgets/spec.md
 * @SuppressWarnings(PHPMD.StaticAccess) VideoContent is a pure helper of static functions.
 */
class PlacementUpdater {
	/**
	 * Apply grid position and size updates to a placement.
	 *
	 * @param WidgetPlacement $placement The placement entity.
	 * @param array $data The update data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/widgets/spec.md
	 */
	public function applyGridUpdates(
		WidgetPlacement $placement,
		array $data,
	): void {
		if (isset($data['gridX']) === true) {
			$placement->setGridX($data['gridX']);
		}

		if (isset($data['gridY']) === true) {
			$placement->setGridY($data['gridY']);
		}

		if (isset($data['gridWidth']) === true) {
			$placement->setGridWidth($data['gridWidth']);
		}

		if (isset($data['gridHeight']) === true) {
			$placement->setGridHeight(
				$data['gridHeight']
			);
		}
	}//end applyGridUpdates()

	/**
	 * Apply display and style updates to a placement.
	 *
	 * @param WidgetPlacement $placement The placement entity.
	 * @param array $data The update data.
	 * @param string $primary The dashboard's primary language, '' when unknown.
	 *
	 * @return void
	 *
	 * @throws InvalidWidgetContentException When the content holds a language map on a path that is not a widget text (HTTP 400).
	 *
	 * @spec openspec/specs/widgets/spec.md
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-a-widget-text-is-stored-per-language-in-the-one-tree-req-wtl-001
	 */
	public function applyDisplayUpdates(
		WidgetPlacement $placement,
		array $data,
		string $primary='',
	): void {
		if (isset($data['isVisible']) === true) {
			$placement->setIsVisible($data['isVisible']);
		}

		if (isset($data['showTitle']) === true) {
			$placement->setShowTitle($data['showTitle']);
		}

		if (isset($data['customTitle']) === true) {
			$placement->setColumnText(field: 'customTitle', value: $data['customTitle'], primary: $primary);
		}

		if (isset($data['customIcon']) === true) {
			$placement->setCustomIcon(
				$data['customIcon']
			);
		}

		if (isset($data['styleConfig']) === true) {
			$placement->setStyleConfigArray(
				$data['styleConfig']
			);
		}

		$this->applyContentUpdates(placement: $placement, data: $data);
	}//end applyDisplayUpdates()

	/**
	 * Apply the content and calculated-field updates of a placement.
	 *
	 * @param WidgetPlacement $placement The placement entity.
	 * @param array $data The update data.
	 *
	 * @return void
	 *
	 * @throws InvalidWidgetContentException When the content holds a language map on a path that is not a widget text (HTTP 400).
	 *
	 * @spec openspec/specs/widgets/spec.md
	 */
	private function applyContentUpdates(WidgetPlacement $placement, array $data): void {
		if (isset($data['content']) === true && is_array($data['content']) === true) {
			self::assertTextMapsOnTextPaths(widgetId: (string)$placement->getWidgetId(), content: $data['content']);
			$placement->setContentArray(
				VideoContent::forWidget(widgetId: (string)$placement->getWidgetId(), content: $data['content'])
			);
		}

		// The calculated fields replace the stored list as a whole (widget-calculated-fields, task 21).
		if (isset($data['calculatedFields']) === true && is_array($data['calculatedFields']) === true) {
			$placement->setCalculatedFieldsArray(fields: $data['calculatedFields']);
		}
	}//end applyContentUpdates()

	/**
	 * Apply mandatory-read acknowledgement updates to a placement and mint
	 * the stable `announcementKey` the first time acknowledgement is
	 * required. REQ-ACK-001.
	 *
	 * When `requiresAcknowledgement` is set to `1` and the placement does
	 * not yet carry an `announcementKey`, a fresh v4 UUID is minted so all
	 * recipients cloned from this (blueprint) placement share one identity
	 * (design D2). Clearing the requirement (`requiresAcknowledgement = 0`)
	 * does not delete the key or any receipts — receipts are retained as
	 * history (REQ-ACK-001 scenario "Clearing the requirement...").
	 *
	 * @param WidgetPlacement $placement The placement entity.
	 * @param array $data The update data.
	 * @param string $primary The dashboard's primary language, '' when unknown.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	public function applyAcknowledgementUpdates(
		WidgetPlacement $placement,
		array $data,
		string $primary='',
	): void {
		$this->applyAcknowledgementRequirement(placement: $placement, data: $data);
		$this->applyAcknowledgementCopy(placement: $placement, data: $data, primary: $primary);
		$this->applyAcknowledgementCadence(placement: $placement, data: $data);
		$this->mintAnnouncementKey(placement: $placement);
	}//end applyAcknowledgementUpdates()

	/**
	 * Apply the `requiresAcknowledgement` toggle when present in the payload.
	 *
	 * The value is coerced through bool then int so any truthy shape the
	 * client sends ("1", true, 1) lands as the canonical 0/1 column value.
	 *
	 * @param WidgetPlacement $placement The placement entity.
	 * @param array $data The update data.
	 *
	 * @return void
	 */
	private function applyAcknowledgementRequirement(
		WidgetPlacement $placement,
		array $data,
	): void {
		if (isset($data['requiresAcknowledgement']) === true) {
			$placement->setRequiresAcknowledgement(
				(int)((bool)$data['requiresAcknowledgement'])
			);
		}
	}//end applyAcknowledgementRequirement()

	/**
	 * Apply the human-facing acknowledgement copy — prompt and deadline.
	 *
	 * Both use `array_key_exists` rather than `isset` so an explicit null
	 * clears the stored value. An empty-string deadline is normalised to
	 * null (no deadline); an empty-string prompt is kept verbatim.
	 *
	 * @param WidgetPlacement $placement The placement entity.
	 * @param array $data The update data.
	 * @param string $primary The dashboard's primary language, '' when unknown.
	 *
	 * @return void
	 */
	private function applyAcknowledgementCopy(
		WidgetPlacement $placement,
		array $data,
		string $primary,
	): void {
		if (array_key_exists('acknowledgementPrompt', $data) === true) {
			$prompt = $data['acknowledgementPrompt'];
			if (is_array($prompt) === false && $prompt !== null) {
				$prompt = (string)$prompt;
			}

			$placement->setColumnText(field: 'acknowledgementPrompt', value: $prompt, primary: $primary);
		}

		if (array_key_exists('acknowledgementDeadline', $data) === true) {
			$deadline = $data['acknowledgementDeadline'];
			$deadlineValue = null;
			if ($deadline !== null && $deadline !== '') {
				$deadlineValue = (string)$deadline;
			}

			$placement->setAcknowledgementDeadline($deadlineValue);
		}
	}//end applyAcknowledgementCopy()

	/**
	 * Apply the re-acknowledgement cadence controls.
	 *
	 * `reacknowledgeOnChange` is a 0/1 flag; `acknowledgementContentVersion`
	 * is only accepted when it is a positive integer so a malformed payload
	 * can never rewind the version and mass-invalidate existing receipts.
	 *
	 * @param WidgetPlacement $placement The placement entity.
	 * @param array $data The update data.
	 *
	 * @return void
	 */
	private function applyAcknowledgementCadence(
		WidgetPlacement $placement,
		array $data,
	): void {
		if (isset($data['reacknowledgeOnChange']) === true) {
			$placement->setReacknowledgeOnChange(
				(int)((bool)$data['reacknowledgeOnChange'])
			);
		}

		if (isset($data['acknowledgementContentVersion']) === true) {
			$version = (int)$data['acknowledgementContentVersion'];
			if ($version >= 1) {
				$placement->setAcknowledgementContentVersion($version);
			}
		}
	}//end applyAcknowledgementCadence()

	/**
	 * Apply the rule match mode when present: `all` or `any`. The
	 * controller refuses any other value before it gets here; anything
	 * else that slips through is stored as `any`.
	 *
	 * @param WidgetPlacement $placement The placement entity.
	 * @param array $data The update data.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
	 */
	public function applyRuleMatch(WidgetPlacement $placement, array $data): void {
		if (isset($data['ruleMatch']) === true) {
			$placement->setRuleMatch(WidgetPlacement::normalRuleMatch(value: $data['ruleMatch']));
		}
	}//end applyRuleMatch()

	/**
	 * Mint the stable announcement identity the first time the requirement
	 * is enabled (REQ-ACK-001 / design D2).
	 *
	 * Once minted the key is never rotated — clearing the requirement keeps
	 * both the key and the receipts so history survives a toggle.
	 *
	 * @param WidgetPlacement $placement The placement entity.
	 *
	 * @return void
	 */
	private function mintAnnouncementKey(WidgetPlacement $placement): void {
		if ($placement->getRequiresAcknowledgement() === 1
			&& ($placement->getAnnouncementKey() === null
			|| $placement->getAnnouncementKey() === '')
		) {
			$placement->setAnnouncementKey((new UuidV4())->generate());
		}
	}//end mintAnnouncementKey()

	/**
	 * Refuse a language map on a content path that is not a widget text of
	 * the type, so a URL or an id never becomes a map.
	 *
	 * @param string               $widgetId The widget type.
	 * @param array<string, mixed> $content  The content sent.
	 *
	 * @return void
	 *
	 * @throws InvalidWidgetContentException When a map sits on another path (HTTP 400, naming the field).
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-a-widget-text-is-stored-per-language-in-the-one-tree-req-wtl-001
	 */
	public static function assertTextMapsOnTextPaths(string $widgetId, array $content): void {
		$stray = WidgetTexts::strayMapPath(content: $content, paths: (new WidgetTexts())->paths(type: $widgetId));
		if ($stray !== null) {
			throw new InvalidWidgetContentException(message: 'content.' . $stray . ' is not a widget text and cannot hold a value per language');
		}
	}//end assertTextMapsOnTextPaths()
}//end class
