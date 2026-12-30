<?php

/**
 * RuleEffect Enum Test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Db
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace Unit\Db;

use OCA\LaunchPad\Db\RuleEffect;
use PHPUnit\Framework\TestCase;

class RuleEffectTest extends TestCase {
	public function testOnlyAnExplicitFalseExcludes(): void {
		$this->assertSame(RuleEffect::Exclude, RuleEffect::fromIncludeFlag(isInclude: false));
		$this->assertSame(RuleEffect::Include, RuleEffect::fromIncludeFlag(isInclude: true));
		$this->assertSame(RuleEffect::Include, RuleEffect::fromIncludeFlag(isInclude: null));
	}
}
