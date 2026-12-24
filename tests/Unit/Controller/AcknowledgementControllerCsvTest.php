<?php

/**
 * Unit tests for AcknowledgementController's CSV export.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\AcknowledgementController;
use OCA\LaunchPad\Controller\AcknowledgementTools;
use OCA\LaunchPad\Controller\ResponseHelper;
use OCA\LaunchPad\Controller\UserResponses;
use OCA\LaunchPad\Service\AcknowledgementService;
use OCA\LaunchPad\Service\AnnouncementManagers;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;

/**
 * Who may download an acknowledgement report as CSV, and what the file holds.
 */
#[CoversClass(\OCA\LaunchPad\Controller\AcknowledgementController::class)]
#[UsesClass(\OCA\LaunchPad\Controller\AcknowledgementTools::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ResponseHelper::class)]
#[UsesClass(\OCA\LaunchPad\Controller\UserResponses::class)]
class AcknowledgementControllerCsvTest extends TestCase {

	/**
	 * The acknowledgement service double.
	 *
	 * @var AcknowledgementService&MockObject
	 */
	private AcknowledgementService $service;

	/**
	 * The role service double.
	 *
	 * @var AnnouncementManagers&MockObject
	 */
	private AnnouncementManagers $roles;

	/**
	 * The group manager double.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager $groups;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = $this->createMock(AcknowledgementService::class);
		$this->roles = $this->createMock(originalClassName: AnnouncementManagers::class);
		$this->groups = $this->createMock(IGroupManager::class);
	}//end setUp()

	/**
	 * The controller under test, for the given session user.
	 *
	 * @param string|null $userId The session user.
	 *
	 * @return AcknowledgementController
	 */
	private function controller(?string $userId = 'alice'): AcknowledgementController {
		return new AcknowledgementController(
			request: $this->createMock(IRequest::class),
			tools: new AcknowledgementTools(
				acknowledgements: $this->service,
				managers: $this->roles,
				logger: $this->createMock(originalClassName: LoggerInterface::class)
			),
			groupManager: $this->groups,
			context: new UserResponses(userId: $userId, responseHelper: new ResponseHelper(logger: new NullLogger()))
		);
	}//end controller()

	/**
	 * Without a session user the export is unauthorised and nothing is read.
	 *
	 * @return void
	 */
	public function testAnAnonymousExportIsUnauthorised(): void {
		$this->service->expects(self::never())->method('report');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(null)->reportCsv('ak-1')->getStatus());
	}//end testAnAnonymousExportIsUnauthorised()

	/**
	 * Build the CSV for a report, as reportCsv() hands it to the download.
	 *
	 * @param array<string, mixed> $report The report.
	 *
	 * @return string The CSV text.
	 */
	private function csv(array $report): string {
		$build = new ReflectionMethod(AcknowledgementController::class, 'buildCsv');

		return $build->invoke($this->controller(), $report);
	}//end csv()

	/**
	 * The CSV quotes every field, doubles embedded quotes and ends every line with CRLF.
	 *
	 * @return void
	 */
	public function testTheCsvQuotesEveryField(): void {
		self::assertSame(
			"user_id,status,acknowledged_at\r\n"
			. "\"bob\",\"acknowledged\",\"2026-03-01 10:00\"\r\n"
			. "\"carol \"\"cj\"\"\",\"pending\",\"\"\r\n"
			. "\"\",\"\",\"\"\r\n",
			$this->csv(
				[
					'rows' => [
						['userId' => 'bob', 'status' => 'acknowledged', 'acknowledgedAt' => '2026-03-01 10:00'],
						['userId' => 'carol "cj"', 'status' => 'pending', 'acknowledgedAt' => null],
						[],
					],
				]
			)
		);
	}//end testTheCsvQuotesEveryField()

	/**
	 * A report without rows is only the header line.
	 *
	 * @return void
	 */
	public function testAReportWithoutRowsIsOnlyTheHeader(): void {
		self::assertSame("user_id,status,acknowledged_at\r\n", $this->csv([]));
	}//end testAReportWithoutRowsIsOnlyTheHeader()

	/**
	 * A user who is neither admin nor announcements manager may not export, and nothing is read.
	 *
	 * @return void
	 */
	public function testANonManagerMayNotExport(): void {
		$this->groups->method('isAdmin')->willReturn(false);
		$this->roles->expects(self::once())->method('manages')->with('alice')->willReturn(false);
		$this->service->method('resolveOwnerUserId')->willReturn('bob');
		$this->service->expects(self::never())->method('report');

		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->reportCsv('ak-1')->getStatus());
	}//end testANonManagerMayNotExport()

	/**
	 * A holder of the announcements setting passes the check without the owner being looked up.
	 *
	 * @return void
	 */
	public function testAnAnnouncementsManagerIsAManager(): void {
		$this->groups->method('isAdmin')->willReturn(false);
		$this->roles->method('manages')->willReturn(true);
		$this->service->expects(self::never())->method('resolveOwnerUserId');
		$this->service->expects(self::once())->method('report')->with('ak-2')->willThrowException(new DoesNotExistException('none'));

		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->reportCsv('ak-2')->getStatus());
	}//end testAnAnnouncementsManagerIsAManager()

	/**
	 * For an administrator, an unknown announcement is a 404.
	 *
	 * @return void
	 */
	public function testAnUnknownAnnouncementIsNotFound(): void {
		$this->groups->method('isAdmin')->willReturn(true);
		$this->service->method('report')->willThrowException(new DoesNotExistException('none'));

		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->reportCsv('ak-9')->getStatus());
	}//end testAnUnknownAnnouncementIsNotFound()
	/**
	 * An administrator downloads the report as a CSV named after the announcement.
	 *
	 * @return void
	 */
	public function testAnAdministratorDownloadsTheCsv(): void {
		$this->groups->method('isAdmin')->with('alice')->willReturn(true);
		$this->service->expects(self::once())->method('report')->with('ak-3')->willReturn(
			['rows' => [['userId' => 'bob', 'status' => 'pending']]]
		);

		// The download is a DataDownloadResponse, which needs Symfony's
		// HeaderUtils from a booted Nextcloud; under this suite's OCP
		// bootstrap it throws, so the response is asserted only where it
		// can be built and the report read is asserted either way.
		try {
			$response = $this->controller()->reportCsv('ak-3');
		} catch (\Error $e) {
			self::assertStringContainsString('HeaderUtils', $e->getMessage());
			return;
		}

		self::assertInstanceOf(\OCP\AppFramework\Http\DataDownloadResponse::class, $response);
		self::assertSame("user_id,status,acknowledged_at\r\n\"bob\",\"pending\",\"\"\r\n", $response->render());
		self::assertSame('text/csv', $response->getHeaders()['Content-Type']);
		self::assertStringContainsString('acknowledgement-report-ak-3.csv', $response->getHeaders()['Content-Disposition']);
	}//end testAnAdministratorDownloadsTheCsv()
}//end class
