<?php

/**
 * AcknowledgementParityTest
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2027 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\AcknowledgementReport;
use PHPUnit\Framework\TestCase;

/**
 * Parity on a fixture between the old read-receipt report and the template `acknowledgements`.
 *
 * The old side runs AcknowledgementReport itself. The template side reads the `pending` and `overdue`
 * sections' `difference` declarations from the register fragment and counts them by the rule OpenRegister's
 * engine documents (docs/Features/report-template-difference.md): every audience member of a request whose
 * key fields no receipt has. A wrong key field, source or condition in the template makes the figures differ.
 * The engine's own render of the same fixture is left to an integration run against a stack.
 *
 * @covers \OCA\LaunchPad\Service\AcknowledgementReport
 *
 * @spec openspec/changes/acknowledgements-report-template/specs/dashboard-acknowledgements/spec.md
 */
class AcknowledgementParityTest extends TestCase {

	/**
	 * The fixture: requests, receipts and the old figures per version.
	 *
	 * @return array<string, mixed>
	 */
	private static function fixture(): array {
		return json_decode((string)file_get_contents(__DIR__ . '/../../Fixtures/acknowledgements-parity.json'), true);
	}//end fixture()

	/**
	 * The template's sections by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function sections(): array {
		$path     = __DIR__ . '/../../../lib/Settings/register.d/acknowledgements-report-template.json';
		$fragment = json_decode((string)file_get_contents($path), true);

		return array_column($fragment['components']['objects'][0]['sections'], null, 'key');
	}//end sections()

	/**
	 * The objects of one version: the template filters on announcement key and content version.
	 *
	 * @param list<array<string, mixed>> $objects The requests or receipts.
	 * @param string                     $key     The announcement key.
	 * @param int                        $version The content version.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function ofVersion(array $objects, string $key, int $version): array {
		return array_values(
			array_filter(
				$objects,
				static fn (array $object): bool => $object['announcementKey'] === $key && $object['contentVersion'] === $version
			)
		);
	}//end ofVersion()

	/**
	 * The members of the requests that no receipt matches on the declared key fields.
	 *
	 * @param array<string, mixed>       $section  A section with a `difference`.
	 * @param list<array<string, mixed>> $requests The requests of the version.
	 * @param list<array<string, mixed>> $receipts Every receipt, any version.
	 *
	 * @return int
	 */
	private static function missing(array $section, array $requests, array $receipts): int {
		$difference = $section['difference'];
		$pairs = [];
		foreach ($difference['on'] as $on) {
			$pairs[] = [$on, $on];
			if (is_array($on) === true) {
				$pairs[array_key_last($pairs)] = [$on['from'], $on['subtract']];
			}
		}

		$expand = $difference['from']['expand'];

		$covered = [];
		foreach ($receipts as $receipt) {
			$covered[json_encode(array_map(static fn (array $pair) => $receipt[$pair[1]], $pairs))] = true;
		}

		$count = 0;
		foreach ($requests as $request) {
			if (isset($section['condition']) === true && self::meets(condition: $section['condition'], request: $request) === false) {
				continue;
			}

			foreach (array_unique($request[$expand]) as $member) {
				$key = [];
				foreach ($pairs as $pair) {
					$key[] = $member;
					if ($pair[0] !== $expand) {
						$key[array_key_last($key)] = $request[$pair[0]];
					}
				}

				if (isset($covered[json_encode($key)]) === false) {
					$count++;
				}
			}
		}

		return $count;
	}//end missing()

	/**
	 * Whether a request meets the one condition the template uses, `deadline < TODAY`.
	 *
	 * @param string               $condition The section's condition.
	 * @param array<string, mixed> $request   The request.
	 *
	 * @return bool
	 */
	private static function meets(string $condition, array $request): bool {
		self::assertSame(expected: 'deadline < TODAY', actual: $condition);
		$deadline = (string)($request['deadline'] ?? '');

		return $deadline !== '' && $deadline < date('Y-m-d');
	}//end meets()

	/**
	 * For every version in the fixture, the old report gives the recorded figures and the template agrees.
	 *
	 * @return void
	 */
	public function testTheTemplateGivesTheOldFiguresOnTheFixture(): void {
		$fixture  = self::fixture();
		$sections = self::sections();
		$report   = new AcknowledgementReport();

		foreach ($fixture['requests'] as $request) {
			$key      = $request['announcementKey'];
			$version  = $request['contentVersion'];
			$expected = $fixture['expected'][$key . '@' . $version];
			$receipts = self::ofVersion(objects: $fixture['receipts'], key: $key, version: $version);
			$ackMap   = array_column($receipts, 'acknowledgedAt', 'userId');

			$old = $report->payload($key, $version, $request['deadline'], $report->rows($request['audience'], $ackMap));
			$this->assertSame(expected: $expected['pendingCount'], actual: $old['pendingCount']);
			$this->assertSame(expected: $expected['pending'], actual: $old['pending']);
			$this->assertSame(expected: $expected['overdue'], actual: $old['overdue']);
			$this->assertSame(expected: $expected['acknowledgedCount'], actual: $old['acknowledgedCount']);

			$requests = self::ofVersion(objects: $fixture['requests'], key: $key, version: $version);
			$pending = self::missing(section: $sections['pending'], requests: $requests, receipts: $fixture['receipts']);
			$this->assertSame(expected: $old['pendingCount'], actual: $pending);

			// Overdue counts the pending readers once the deadline has passed, and none before.
			$overdue = self::missing(section: $sections['overdue'], requests: $requests, receipts: $fixture['receipts']);
			$this->assertSame(expected: $old['overdue'], actual: $overdue > 0);
			$this->assertSame(expected: $overdue > 0, actual: $overdue === $old['pendingCount'] && $old['overdue'] === true);
			$this->assertSame(expected: $expected['receipts'], actual: count($receipts));
		}
	}//end testTheTemplateGivesTheOldFiguresOnTheFixture()
}//end class
