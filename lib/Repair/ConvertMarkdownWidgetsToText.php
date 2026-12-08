<?php
/**
 * ConvertMarkdownWidgetsToText
 *
 * Repair step: every Markdown widget becomes a Text widget in Markdown mode,
 * with the same text, so the one widget for Markdown is Text with its editor
 * (#3777, Ruben's decision 8 Dec 2026). Idempotent: a converted widget is a
 * Text widget and is not found again.
 *
 * @category Repair
 * @package  OCA\LaunchPad\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Repair;

use DateTimeImmutable;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Turns every Markdown widget into a Text widget in Markdown mode.
 *
 * @spec openspec/specs/widgets/spec.md
 */
class ConvertMarkdownWidgetsToText implements IRepairStep {
	/**
	 * Constructor.
	 *
	 * @param LoggerInterface       $logger     For a step that could not finish.
	 * @param WidgetPlacementMapper $placements The widget placements.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly WidgetPlacementMapper $placements,
	) {
	}//end __construct()

	/**
	 * The step's name in the upgrade output.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/widgets/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Turn Markdown widgets into Text widgets in Markdown mode';
	}//end getName()

	/**
	 * Convert every Markdown widget; a failure is a warning, never a failed upgrade.
	 *
	 * @param IOutput $output The upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/widgets/spec.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$changed = 0;
		try {
			foreach ($this->placements->findByWidgetId(widgetId: 'markdown') as $markdown) {
				$this->convert(markdown: $markdown);
				$changed++;
			}
		} catch (Throwable $e) {
			$this->logger->warning(message: '[ConvertMarkdownWidgetsToText] could not convert the Markdown widgets: ' . $e->getMessage());
			$output->warning(message: 'Markdown widgets stay Markdown widgets: ' . $e->getMessage());
			return;
		}

		$output->info(message: sprintf('%d Markdown widget(s) are Text widgets in Markdown mode.', $changed));
	}//end run()

	/**
	 * One Markdown widget as a Text widget: its text (a translated map
	 * stays a map) in `text`, Markdown mode, the rest of its content kept.
	 *
	 * @param WidgetPlacement $markdown The Markdown placement.
	 *
	 * @return void
	 */
	private function convert(WidgetPlacement $markdown): void {
		$content = $markdown->getContentArray();
		$content['text'] = ($content['markdown'] ?? '');
		$content['contentMode'] = 'markdown';
		unset($content['markdown']);

		$markdown->setWidgetId('text');
		$markdown->setContentArray(content: $content);
		$markdown->setUpdatedAt((new DateTimeImmutable())->format(format: 'Y-m-d H:i:s'));
		$this->placements->update(entity: $markdown);
	}//end convert()
}//end class
