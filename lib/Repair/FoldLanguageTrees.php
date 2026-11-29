<?php

/**
 * FoldLanguageTrees: the upgrade step that folds the per-language widget
 * tree copies into the one tree (REQ-WTL-004). Idempotent: a second run
 * finds nothing new to fold.
 *
 * @category  Repair
 * @package   OCA\LaunchPad\Repair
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

namespace OCA\LaunchPad\Repair;

use OCA\LaunchPad\Service\LanguageFold;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Folds the language tree copies on upgrade and logs one line per dashboard.
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-per-language-tree-copies-are-folded-into-the-one-tree-req-wtl-004
 *
 * @SuppressWarnings(PHPMD.StaticAccess) LanguageFold::reportLine() is a pure formatter of one report entry.
 */
class FoldLanguageTrees implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param LanguageFold $fold The fold.
	 */
	public function __construct(
		private readonly LanguageFold $fold,
	) {
	}//end __construct()

	/**
	 * The step's name in the upgrade output.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-per-language-tree-copies-are-folded-into-the-one-tree-req-wtl-004
	 */
	#[\Override]
	public function getName(): string {
		return 'Fold the widget tree copies of each dashboard language into the one widget tree';
	}//end getName()

	/**
	 * Fold and report.
	 *
	 * @param IOutput $output The upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-per-language-tree-copies-are-folded-into-the-one-tree-req-wtl-004
	 */
	#[\Override]
	public function run(IOutput $output): void {
		foreach ($this->fold->foldAll() as $line) {
			$output->info(message: LanguageFold::reportLine(line: $line));
		}
	}//end run()
}//end class
