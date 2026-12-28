<?php

/**
 * RdpTileDownload
 *
 * Reads a remote-desktop tile and builds its `.rdp` file download, for
 * TileLaunchController. Kept apart so the controller only checks who may
 * view the tile and answers.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use InvalidArgumentException;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Kernel\Contracts\RdpFileWriterInterface;
use OCA\LaunchPad\Service\TileLinkValidator;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDisplayResponse;

/**
 * The `.rdp` file of a remote-desktop tile in RDP mode.
 *
 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/tasks.md#task-3
 */
class RdpTileDownload {
	/**
	 * Constructor.
	 *
	 * @param WidgetPlacementMapper  $placements Reads the tile.
	 * @param TileLinkValidator      $links      Checks the tile's RDP connection again before it is written.
	 * @param RdpFileWriterInterface $rdpFiles   Writes the file.
	 */
	public function __construct(
		private readonly WidgetPlacementMapper $placements,
		private readonly TileLinkValidator $links,
		private readonly RdpFileWriterInterface $rdpFiles,
	) {
	}//end __construct()

	/**
	 * The download of a placement's `.rdp` file.
	 *
	 * @param int $placementId The tile's placement id.
	 *
	 * @return DataDisplayResponse|null The file, or null when the placement does not exist or is not a remote-desktop tile with a valid RDP connection.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/specs/tiles/spec.md#requirement-a-tile-can-start-a-remote-desktop-or-a-published-program-req-tlt-002
	 * @spec openspec/specs/tiles/spec.md#requirement-req-tile-placement-inline-content-placement-model-promoted-to-canonical
	 */
	public function response(int $placementId): ?DataDisplayResponse {
		try {
			$placement = $this->placements->find(id: $placementId);
			// REQ-TILE-PLACEMENT: a tile made with the form keeps its link type in content.
			if ($placement->linkTileField(field: 'linkType') !== TileLinkValidator::TYPE_REMOTE) {
				return null;
			}

			$connection = $this->links->rdpConnection(content: $placement->getContentArray());
		} catch (DoesNotExistException | InvalidArgumentException) {
			return null;
		}

		return $this->download(placement: $placement, connection: $connection);
	}//end response()

	/**
	 * The .rdp file of a connection, named after the tile.
	 *
	 * @param WidgetPlacement $placement  The placement, for the tile title.
	 * @param array           $connection The remote desktop connection.
	 *
	 * @return DataDisplayResponse
	 */
	private function download(WidgetPlacement $placement, array $connection): DataDisplayResponse {
		$response = new DataDisplayResponse(
			data: $this->rdpFiles->contents(connection: $connection),
			statusCode: Http::STATUS_OK
		);
		// After construction: DataDisplayResponse sets an inline disposition of its own.
		$response->addHeader(name: 'Content-Type', value: RdpFileWriterInterface::MEDIA_TYPE);
		$response->addHeader(
			name: 'Content-Disposition',
			value: $this->rdpFiles->disposition(fileName: $this->rdpFiles->fileName(title: $placement->linkTileField(field: 'title')))
		);
		return $response;
	}//end download()
}//end class
