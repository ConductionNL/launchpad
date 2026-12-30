<?php

/**
 * MetadataFilterQuery unit tests (REQ-MDFL-007, REQ-MDUI-003).
 *
 * @category  Test
 * @package   Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-metadata-fields/spec.md
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\MetadataFilterQuery;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The metadata filters of a dashboard list request.
 */
#[CoversClass(MetadataFilterQuery::class)]
class MetadataFilterQueryTest extends TestCase {

	/**
	 * A plain dotted filter and a bounded one are read from the raw query.
	 *
	 * @return void
	 */
	public function testDottedFiltersAreReadFromTheRawQuery(): void {
		$this->assertSame(
			['department' => 'hr', 'start' => ['from' => '2026-01-01', 'to' => '2026-12-31']],
			(new MetadataFilterQuery())->fromQueryString('metadata.department=hr&metadata.start.from=2026-01-01&metadata.start.to=2026-12-31')
		);
	}//end testDottedFiltersAreReadFromTheRawQuery()

	/**
	 * Names that are not metadata filters, or too deep, or empty are ignored.
	 *
	 * @return void
	 */
	public function testOtherParametersAreIgnored(): void {
		$this->assertSame([], (new MetadataFilterQuery())->fromQueryString('limit=5&metadata.=x&metadata.a.b.c=1&metadata.flag'));
	}//end testOtherParametersAreIgnored()

	/**
	 * Values and names are url-decoded.
	 *
	 * @return void
	 */
	public function testValuesAreDecoded(): void {
		$this->assertSame(['team'=> 'a b'], (new MetadataFilterQuery())->fromQueryString('metadata.team=a%20b'));
	}//end testValuesAreDecoded()

	/**
	 * The bracket form of the parsed parameters and the dotted form of the raw query merge,
	 * and the dotted form wins on a clash.
	 *
	 * @return void
	 */
	public function testBothFormsMergeAndTheDottedFormWins(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->with('metadata')->willReturn(['team' => 'old', 'region' => 'north']);
		$request->method('getRequestUri')->willReturn('/apps/launchpad/api/dashboards?metadata.team=new');

		$this->assertSame(['team' => 'new', 'region' => 'north'], (new MetadataFilterQuery())->fromRequest($request));
	}//end testBothFormsMergeAndTheDottedFormWins()

	/**
	 * Without any metadata parameter the filters are empty.
	 *
	 * @return void
	 */
	public function testARequestWithoutFiltersGivesNone(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn(null);
		$request->method('getRequestUri')->willReturn('/apps/launchpad/api/dashboards');

		$this->assertSame([], (new MetadataFilterQuery())->fromRequest($request));
	}//end testARequestWithoutFiltersGivesNone()
}//end class
