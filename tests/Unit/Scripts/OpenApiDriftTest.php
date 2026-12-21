<?php

/**
 * Unit tests for the regeneration half of `composer lint:openapi` (governance-rest-api-reference D3).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Scripts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/rest-api-reference/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Scripts;

use OCA\LaunchPad\Scripts\OpenApiDocument;
use OCA\LaunchPad\Scripts\OpenApiDrift;
use OCA\LaunchPad\Scripts\OpenApiGenerator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3).'/scripts/OpenApiDocument.php';
require_once dirname(__DIR__, 3).'/scripts/OpenApiDrift.php';

/**
 * The committed document must be exactly what the generator writes.
 */
#[CoversNothing]
class OpenApiDriftTest extends TestCase {

	/**
	 * An identical document passes.
	 *
	 * @return void
	 */
	public function testIdenticalDocumentsPass(): void {
		self::assertSame(expected: [], actual: OpenApiDrift::problems(committed: "{}\n", generated: "{}\n"));
	}//end testIdenticalDocumentsPass()

	/**
	 * A document that was not regenerated fails, naming the operation that changed.
	 *
	 * @return void
	 */
	public function testStaleDocumentFailsNamingTheOperation(): void {
		$fresh = ['openapi' => '3.1.0', 'paths' => ['/gadgets' => ['get' => ['summary' => 'New'], 'post' => ['summary' => 'Same']]]];
		$stale = ['openapi' => '3.1.0', 'paths' => ['/gadgets' => ['get' => ['summary' => 'Old'], 'post' => ['summary' => 'Same']]]];

		$problems = OpenApiDrift::problems(committed: OpenApiGenerator::encode(document: $stale), generated: OpenApiGenerator::encode(document: $fresh));

		self::assertCount(expectedCount: 2, haystack: $problems);
		self::assertStringContainsString(needle: 'composer openapi:generate', haystack: $problems[0]);
		self::assertSame(expected: '  changed: GET /gadgets', actual: $problems[1]);
	}//end testStaleDocumentFailsNamingTheOperation()

	/**
	 * A changed section outside the paths is named too, and long lists are cut.
	 *
	 * @return void
	 */
	public function testChangedSectionsAndLongLists(): void {
		$paths = [];
		for ($i = 0; $i < 12; $i++) {
			$paths['/p'.$i] = ['get' => ['summary' => 'a']];
		}

		$changed = OpenApiDrift::changedParts(
			committed: ['info' => ['title' => 'A'], 'paths' => $paths],
			generated: ['info' => ['title' => 'B'], 'paths' => []]
		);
		self::assertSame(expected: 'info', actual: $changed[0]);
		self::assertCount(expectedCount: 13, haystack: $changed);

		$problems = OpenApiDrift::problems(
			committed: OpenApiGenerator::encode(document: ['paths' => $paths]),
			generated: OpenApiGenerator::encode(document: ['paths' => []])
		);
		self::assertSame(expected: '  ... and 2 more', actual: end($problems));
	}//end testChangedSectionsAndLongLists()

	/**
	 * The committed openapi.json is current, OpenAPI 3.1, and uses no 3.0-only `nullable`.
	 *
	 * @return void
	 */
	public function testTheCommittedDocumentIsCurrent(): void {
		$root      = dirname(__DIR__, 3);
		$committed = (string) file_get_contents($root.'/openapi.json');

		self::assertSame(expected: [], actual: OpenApiDrift::problems(committed: $committed, generated: OpenApiDocument::encodedFor(root: $root)));
		self::assertSame(expected: '3.1.0', actual: json_decode($committed, true)['openapi']);
		self::assertStringNotContainsString(needle: '"nullable"', haystack: $committed);
	}//end testTheCommittedDocumentIsCurrent()

	/**
	 * The document carries the app version of info.xml, the value the release workflow writes into it.
	 *
	 * @return void
	 */
	public function testTheDocumentVersionIsTheAppVersion(): void {
		$root = dirname(__DIR__, 3);

		self::assertSame(
			expected: OpenApiDocument::appVersion(infoXml: (string) file_get_contents($root.'/appinfo/info.xml')),
			actual: OpenApiDocument::build(root: $root)['info']['version']
		);
		$spaced = "<info>\n\t<version> 1.2.3-unstable.4 </version>\n</info>";
		self::assertSame(expected: '1.2.3-unstable.4', actual: OpenApiDocument::appVersion(infoXml: $spaced));
		self::assertNull(actual: OpenApiDocument::appVersion(infoXml: '<info><name>x</name></info>'));
	}//end testTheDocumentVersionIsTheAppVersion()

	/**
	 * Empty JSON objects survive decoding, so the overlay writes `{}` back, not `[]`.
	 *
	 * @return void
	 */
	public function testDecodedKeepsEmptyObjects(): void {
		$decoded = OpenApiDocument::decoded(value: json_decode('{"a": {}, "b": [], "c": {"d": 1}}', false));

		self::assertSame(expected: '{"a":{},"b":[],"c":{"d":1}}', actual: json_encode($decoded));
	}//end testDecodedKeepsEmptyObjects()
}//end class
