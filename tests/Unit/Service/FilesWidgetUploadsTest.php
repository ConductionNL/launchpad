<?php

/**
 * FilesWidgetUploads rejects an upload before it touches storage.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Service
 *
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Service;

use OCA\LaunchPad\Service\FilesWidgetMimeFilter;
use OCA\LaunchPad\Service\FilesWidgetUploads;
use OCA\LaunchPad\Service\FilesWidgetUploadTarget;
use OCP\Files\Folder;
use PHPUnit\Framework\TestCase;

/**
 * Each rejected entry is reported by name with its reason and nothing is written.
 */
class FilesWidgetUploadsTest extends TestCase {

	/**
	 * Entries that fail the checks land in the error list and are never stored.
	 *
	 * @return void
	 */
	public function testRejectedEntriesAreReportedAndNothingIsStored(): void {
		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->expects($this->never())->method('newFile');
		$described = 0;
		$uploads = new FilesWidgetUploads(
			mimeFilter: new FilesWidgetMimeFilter(),
			describe: static function () use (&$described): array {
				$described++;
				return [];
			}
		);

		$result = $uploads->storeUploads(
			target: new FilesWidgetUploadTarget(folder: $folder, mimeFilter: []),
			uploadedFiles: [
				['name' => 'big.bin', 'tmp_name' => '', 'size' => 1, 'error' => UPLOAD_ERR_INI_SIZE],
				['name' => 'forged.txt', 'tmp_name' => '/tmp/not-an-upload', 'size' => 1, 'error' => UPLOAD_ERR_OK],
				['name' => '', 'tmp_name' => '', 'size' => 0, 'error' => UPLOAD_ERR_NO_FILE],
			]
		);

		$this->assertSame(expected: [], actual: $result['uploaded']);
		$this->assertSame(
			expected: [
				['name' => 'big.bin', 'error' => 'file_too_large'],
				['name' => 'forged.txt', 'error' => 'upload_failed'],
				['name' => '', 'error' => 'upload_failed'],
			],
			actual: $result['errors']
		);
		$this->assertSame(expected: 0, actual: $described);
	}//end testRejectedEntriesAreReportedAndNothingIsStored()
}//end class
