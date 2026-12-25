<?php

/**
 * OfficeFileRequest Test
 *
 * The request for a new office document (REQ-OFT-002).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\OfficeFileRequest;
use OCA\LaunchPad\Service\OfficeTilesService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\OfficeFileRequest::class)]
class OfficeFileRequestTest extends TestCase {

	/**
	 * The folder defaults to the documents folder; a given one is kept.
	 *
	 * @return void
	 */
	public function testFolderDefaultsToDocuments(): void {
		$default = new OfficeFileRequest(creatorId: 'richdocuments:.docx', name: 'Notulen');
		$custom = new OfficeFileRequest(creatorId: 'richdocuments:.xlsx', name: 'Plan', folder: '/Projects');

		$this->assertSame(['richdocuments:.docx', 'Notulen', OfficeTilesService::DEFAULT_FOLDER], [$default->creatorId, $default->name, $default->folder]);
		$this->assertSame('/Projects', $custom->folder);
	}//end testFolderDefaultsToDocuments()
}//end class
