<?php

/**
 * RdpTileDownload Test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/tasks.md#task-3
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\RdpTileDownload;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\RdpFileWriter;
use OCA\LaunchPad\Service\TileLinkValidator;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The `.rdp` download of a remote-desktop tile, without the access check.
 */
#[CoversClass(RdpTileDownload::class)]
#[UsesClass(RdpFileWriter::class)]
#[UsesClass(TileLinkValidator::class)]
#[UsesClass(WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
#[UsesClass(\OCA\LaunchPad\Service\RdpConnectionFields::class)]
class RdpTileDownloadTest extends TestCase {

	/**
	 * The placement mapper.
	 *
	 * @var WidgetPlacementMapper&MockObject
	 */
	private WidgetPlacementMapper&MockObject $placements;

	/**
	 * Set up the mapper mock.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->placements = $this->createMock(WidgetPlacementMapper::class);
	}//end setUp()

	/**
	 * The download under test, with the real validator and writer.
	 *
	 * @return RdpTileDownload
	 */
	private function download(): RdpTileDownload {
		return new RdpTileDownload(
			placements: $this->placements,
			links: new TileLinkValidator(settings: $this->createMock(AdminSettingsService::class)),
			rdpFiles: new RdpFileWriter()
		);
	}//end download()

	/**
	 * A tile placement of the given link type.
	 *
	 * @param string               $type    The link type.
	 * @param array<string, mixed> $content The placement content.
	 *
	 * @return WidgetPlacement
	 */
	private static function tile(string $type, array $content): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setTileTitle('Belastingen (oud)');
		$placement->setTileLinkType($type);
		$placement->setContentArray($content);
		return $placement;
	}//end tile()

	/**
	 * An RDP tile gives a download with the RDP media type, an attachment name and the connection.
	 *
	 * @return void
	 */
	public function testAnRdpTileGivesItsFile(): void {
		$this->placements->expects($this->once())->method('find')->with(7)->willReturn(self::tile(
			type: 'remote-desktop',
			content: ['remote' => ['mode' => 'rdp', 'host' => 'rds01.gemeente.local']]
		));

		$response = $this->download()->response(placementId: 7);

		$this->assertNotNull($response);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$headers = (new ReflectionProperty(Response::class, 'headers'))->getValue($response);
		$this->assertSame('application/x-rdp', $headers['Content-Type']);
		$this->assertStringStartsWith('attachment; filename="Belastingen (oud).rdp"', $headers['Content-Disposition']);
		$this->assertStringContainsString("full address:s:rds01.gemeente.local\r\n", $response->render());
	}//end testAnRdpTileGivesItsFile()

	/**
	 * Another link type, a gateway tile, an unsafe host or a missing placement give no file.
	 *
	 * @return void
	 */
	public function testATileWithoutAnRdpConnectionGivesNothing(): void {
		$this->placements->method('find')->willReturnOnConsecutiveCalls(
			self::tile(type: 'url', content: []),
			self::tile(type: 'remote-desktop', content: ['remote' => ['mode' => 'gateway', 'url' => 'https://desktop.gemeente.nl/']]),
			self::tile(type: 'remote-desktop', content: ['remote' => ['mode' => 'rdp', 'host' => "pc12\r\nusername:s:admin"]]),
			$this->throwException(new DoesNotExistException('gone'))
		);
		$download = $this->download();

		for ($i = 0; $i < 4; $i++) {
			$this->assertNull($download->response(placementId: 7));
		}
	}//end testATileWithoutAnRdpConnectionGivesNothing()
}//end class
