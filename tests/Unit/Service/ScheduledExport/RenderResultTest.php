<?php

/**
 * RenderResultTest
 *
 * @category  Test
 * @package   Unit\Service\ScheduledExport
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

namespace Unit\Service\ScheduledExport;

use OCA\LaunchPad\Service\ScheduledExport\RenderResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A rendered export: its media type by format, its content hash and its audit record.
 */
#[CoversClass(RenderResult::class)]
class RenderResultTest extends TestCase {

	/**
	 * Each export format maps to its media type, and an unknown one to a binary download.
	 *
	 * @return void
	 */
	public function testMimeTypeFollowsTheFormat(): void {
		$expected = [
			'pdf'  => 'application/pdf',
			'png'  => 'image/png',
			'csv'  => 'text/csv',
			'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'odt'  => 'application/octet-stream',
		];

		foreach ($expected as $format => $mime) {
			$result = new RenderResult(format: (string) $format, filename: 'export.'.$format, content: 'x');
			$this->assertSame(expected: $mime, actual: $result->mimeType(), message: $format);
		}
	}//end testMimeTypeFollowsTheFormat()

	/**
	 * The hash is the SHA-256 of the content, and changes when the content does.
	 *
	 * @return void
	 */
	public function testSha256HashesTheContent(): void {
		$one = new RenderResult(format: 'csv', filename: 'a.csv', content: 'abc');
		$two = new RenderResult(format: 'csv', filename: 'a.csv', content: 'abd');

		$this->assertSame(
			expected: 'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad',
			actual: $one->sha256()
		);
		$this->assertNotSame(expected: $one->sha256(), actual: $two->sha256());
	}//end testSha256HashesTheContent()

	/**
	 * The audit record names format, byte size (not characters), hash, path and filename, never the content.
	 *
	 * @return void
	 */
	public function testToAuditDescribesTheResultWithoutItsContent(): void {
		$result = new RenderResult(format: 'pdf', filename: 'week.pdf', content: 'é€', storagePath: '/exports/week.pdf');

		$audit = $result->toAudit();

		$this->assertSame(
			expected: [
				'format'      => 'pdf',
				'sizeBytes'   => 5,
				'sha256'      => hash('sha256', 'é€'),
				'storagePath' => '/exports/week.pdf',
				'filename'    => 'week.pdf',
			],
			actual: $audit
		);
		$this->assertNotContains(needle: 'é€', haystack: $audit);
	}//end testToAuditDescribesTheResultWithoutItsContent()

	/**
	 * A result that was not stored has a null storage path in its audit record.
	 *
	 * @return void
	 */
	public function testToAuditHasNoStoragePathWhenNotStored(): void {
		$audit = (new RenderResult(format: 'csv', filename: 'a.csv', content: ''))->toAudit();

		$this->assertNull(actual: $audit['storagePath']);
		$this->assertSame(expected: 0, actual: $audit['sizeBytes']);
	}//end testToAuditHasNoStoragePathWhenNotStored()
}//end class
