<?php

/**
 * RuleEffect Enum
 *
 * Whether a conditional rule shows a widget to the people it matches
 * (include) or hides it from them (exclude).
 *
 * @category  Database
 * @package   OCA\LaunchPad\Db
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Db;

/**
 * The effect of a conditional rule on the people it matches.
 */
enum RuleEffect {
	case Include;
	case Exclude;

	/**
	 * The effect for a request's include flag: only an explicit false excludes.
	 *
	 * @param bool|null $isInclude The include flag, null when it was not given.
	 *
	 * @return self Exclude for false, Include otherwise.
	 *
	 * @spec openspec/specs/conditional-visibility/spec.md
	 */
	public static function fromIncludeFlag(?bool $isInclude): self {
		if ($isInclude === false) {
			return self::Exclude;
		}

		return self::Include;
	}//end fromIncludeFlag()
}//end enum
