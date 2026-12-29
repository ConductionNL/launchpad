<?php

/**
 * CssDeclarationJudge Test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\CssDeclarationJudge;
use OCA\LaunchPad\Service\DashboardLook;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CssDeclarationJudge::class)]
#[UsesClass(DashboardLook::class)]
class CssDeclarationJudgeTest extends TestCase {

	private CssDeclarationJudge $judge;

	protected function setUp(): void {
		parent::setUp();
		$this->judge = new CssDeclarationJudge();
	}//end setUp()

	public function testASafeDeclarationHasNoProblem(): void {
		$this->assertNull($this->judge->problem(property: 'color', value: 'red'));
		$this->assertNull($this->judge->problem(property: '--brand-colour', value: '#fff'));
	}//end testASafeDeclarationHasNoProblem()

	/**
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function refusedProvider(): array {
		return [
			'bad property name'  => ['1color', 'red', 'unreadable CSS'],
			'empty value'        => ['color', '', 'unreadable CSS'],
			'behavior'           => ['behavior', 'url(x.htc)', 'behavior'],
			'moz binding'        => ['-moz-binding', 'none', '-moz-binding'],
			'escape'             => ['color', 're\\64', 'escapes'],
			'markup'             => ['content', '"<b>"', 'markup'],
			'expression'         => ['width', 'EXPRESSION(1)', 'expression()'],
			'javascript'         => ['background', 'javascript:alert(1)', 'javascript:'],
			'vbscript'           => ['background', 'vbscript:x', 'javascript:'],
			'image set'          => ['background', 'image-set(a 1x)', 'url() to another site'],
			'other site'         => ['background', 'url(https://example.com/a.png)', 'url() to another site'],
			'parent path'        => ['background', 'url(/apps/launchpad/resource/../a)', 'url() to another site'],
			'unparsable url'     => ['background', 'url(a b)', 'url() to another site'],
		];
	}//end refusedProvider()

	#[DataProvider('refusedProvider')]
	public function testARefusedDeclarationSaysWhy(string $property, string $value, string $expected): void {
		$this->assertSame($expected, $this->judge->problem(property: $property, value: $value));
	}//end testARefusedDeclarationSaysWhy()

	public function testAResourceWithAnotherExtensionIsRefusedAndAnImageIsKept(): void {
		$this->assertSame(
			'url() to another site',
			$this->judge->problem(property: 'background', value: 'url(/apps/launchpad/resource/script.php)')
		);
		$this->assertNull($this->judge->problem(property: 'background', value: 'url("/apps/launchpad/resource/logo.png")'));
	}//end testAResourceWithAnotherExtensionIsRefusedAndAnImageIsKept()
}//end class
