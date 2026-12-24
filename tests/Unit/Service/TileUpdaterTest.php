<?php

/**
 * Unit tests for TileUpdater: defaults on create, partial field updates on edit.
 *
 * @category Test
 * @package  Unit\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Exception\InvalidWidgetContentException;
use OCA\LaunchPad\Service\TileLinkValidator;
use OCA\LaunchPad\Service\TileUpdater;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\TileUpdater::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Service\TileLinkValidator::class)]
#[UsesClass(\OCA\LaunchPad\Service\TileLinkTarget::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
class TileUpdaterTest extends TestCase {
	public function testApplyTileConfigFillsDefaultsForAnEmptyPayload(): void {
		$placement = new WidgetPlacement();

		(new TileUpdater())->applyTileConfig(placement: $placement, tileData: []);

		$this->assertSame('custom', $placement->getTileType());
		$this->assertSame('New Tile', $placement->getTileTitle());
		$this->assertSame('icon-link', $placement->getTileIcon());
		$this->assertSame('class', $placement->getTileIconType());
		$this->assertSame('', $placement->getTileBackgroundColor());
		$this->assertSame('#ffffff', $placement->getTileTextColor());
		$this->assertSame('app', $placement->getTileLinkType());
		$this->assertSame('', $placement->getTileLinkValue());
	}

	public function testApplyTileConfigMapsTheShortPayloadKeys(): void {
		$placement = new WidgetPlacement();

		(new TileUpdater())->applyTileConfig(
			placement: $placement,
			tileData: [
				'title' => 'Wiki',
				'icon' => 'mdi-book',
				'iconType' => 'mdi',
				'bgColor' => '#112233',
				'txtColor' => '#000000',
				'linkType' => 'url',
				'linkVal' => 'https://wiki.example.org',
			]
		);

		$this->assertSame('custom', $placement->getTileType());
		$this->assertSame('Wiki', $placement->getTileTitle());
		$this->assertSame('mdi-book', $placement->getTileIcon());
		$this->assertSame('mdi', $placement->getTileIconType());
		$this->assertSame('#112233', $placement->getTileBackgroundColor());
		$this->assertSame('#000000', $placement->getTileTextColor());
		$this->assertSame('url', $placement->getTileLinkType());
		$this->assertSame('https://wiki.example.org', $placement->getTileLinkValue());
	}

	public function testApplyTileUpdatesChangesOnlyTheKeysPresent(): void {
		$placement = new WidgetPlacement();
		$updater = new TileUpdater();
		$updater->applyTileConfig(placement: $placement, tileData: []);

		$updater->applyTileUpdates(
			placement: $placement,
			data: ['tileTitle' => 'Renamed', 'tileLinkValue' => 'files']
		);

		$this->assertSame('Renamed', $placement->getTileTitle());
		$this->assertSame('files', $placement->getTileLinkValue());
		$this->assertSame('icon-link', $placement->getTileIcon());
		$this->assertSame('', $placement->getTileBackgroundColor());
		$this->assertSame('app', $placement->getTileLinkType());
	}

	public function testApplyTileUpdatesAppliesEveryTileField(): void {
		$placement = new WidgetPlacement();

		(new TileUpdater())->applyTileUpdates(
			placement: $placement,
			data: [
				'tileTitle' => 'T',
				'tileIcon' => 'I',
				'tileIconType' => 'svg',
				'tileBackgroundColor' => '#aaaaaa',
				'tileTextColor' => '#bbbbbb',
				'tileLinkType' => 'url',
				'tileLinkValue' => '/x',
			]
		);

		$this->assertSame('T', $placement->getTileTitle());
		$this->assertSame('I', $placement->getTileIcon());
		$this->assertSame('svg', $placement->getTileIconType());
		$this->assertSame('#aaaaaa', $placement->getTileBackgroundColor());
		$this->assertSame('#bbbbbb', $placement->getTileTextColor());
		$this->assertSame('url', $placement->getTileLinkType());
		$this->assertSame('/x', $placement->getTileLinkValue());
	}

	public function testApplyTileUpdatesIgnoresNullValues(): void {
		$placement = new WidgetPlacement();
		$updater = new TileUpdater();
		$updater->applyTileConfig(placement: $placement, tileData: ['title' => 'Keep']);

		$updater->applyTileUpdates(placement: $placement, data: ['tileTitle' => null]);

		$this->assertSame('Keep', $placement->getTileTitle());
	}

	/**
	 * A new sso tile stores the address the validator returns, from the content it was created with.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/tasks.md#task-2
	 */
	public function testANewLaunchTileStoresTheCheckedLink(): void {
		$content = ['sso' => ['template' => 'entra', 'appId' => 'a1b2c3']];
		$links = $this->createMock(TileLinkValidator::class);
		$links->expects($this->once())->method('check')
			->with('sso', 'https://typed.example/', $content)
			->willReturn('https://launcher.myapps.microsoft.com/api/signin/a1b2c3');
		$placement = new WidgetPlacement();

		(new TileUpdater(links: $links))->applyTileConfig(
			placement: $placement,
			tileData: ['linkType' => 'sso', 'linkVal' => 'https://typed.example/', 'content' => $content]
		);

		$this->assertSame('https://launcher.myapps.microsoft.com/api/signin/a1b2c3', $placement->getTileLinkValue());
		$this->assertSame($content, $placement->getContentArray());
	}

	/**
	 * A new link tile needs a web address (#3486); spaces alone are none.
	 * Every way in (the tile route, MCP) creates through applyTileConfig.
	 *
	 * @return void
	 */
	public function testANewLinkTileWithoutAnAddressIsRefused(): void {
		foreach (['', '   '] as $address) {
			try {
				(new TileUpdater())->applyTileConfig(placement: new WidgetPlacement(), tileData: ['linkType' => 'url', 'linkVal' => $address]);
				$this->fail(message: 'An empty address was stored.');
			} catch (InvalidWidgetContentException $e) {
				$this->assertSame(expected: 'A link tile needs a web address.', actual: $e->getMessage());
			}
		}
	}

	/**
	 * An update may not clear a link tile's address, but an update that
	 * leaves the link alone still saves an older tile stored without one.
	 *
	 * @return void
	 */
	public function testAnUpdateMayNotClearTheAddress(): void {
		$placement = new WidgetPlacement();
		$placement->setTileLinkType('url');
		$placement->setTileLinkValue('');
		(new TileUpdater())->applyTileUpdates(placement: $placement, data: ['tileTitle' => 'Wiki']);
		$this->assertSame(expected: 'Wiki', actual: $placement->getTileTitle());

		$placement->setTileLinkValue('https://wiki.example.org');
		$this->expectException(InvalidWidgetContentException::class);
		(new TileUpdater())->applyTileUpdates(placement: $placement, data: ['tileLinkValue' => ' ']);
	}

	/**
	 * An update that only turns a tile into a link tile is checked too.
	 *
	 * @return void
	 */
	public function testAnUpdateToALinkTileNeedsAnAddress(): void {
		$placement = new WidgetPlacement();
		$placement->setTileLinkType('app');
		$placement->setTileLinkValue('');

		$this->expectException(InvalidWidgetContentException::class);
		(new TileUpdater())->applyTileUpdates(placement: $placement, data: ['tileLinkType' => 'url']);
	}

	/**
	 * A refused check leaves the save failing (HTTP 400 at the API).
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/tasks.md#task-2
	 */
	public function testARefusedLaunchTileThrows(): void {
		$links = $this->createMock(TileLinkValidator::class);
		$links->method('check')->willThrowException(new InvalidArgumentException('The scheme "javascript" is never allowed on a tile.'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('javascript');
		(new TileUpdater(links: $links))->applyTileConfig(
			placement: new WidgetPlacement(),
			tileData: ['linkType' => 'program', 'linkVal' => 'javascript:alert(1)']
		);
	}

	/**
	 * An update that changes only the content of a launch tile is checked too.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/tasks.md#task-2
	 */
	public function testAnUpdateIsCheckedOnTheFinalState(): void {
		$placement = new WidgetPlacement();
		$placement->setTileLinkType('remote-desktop');
		$placement->setTileLinkValue('');
		$placement->setContentArray(['remote' => ['mode' => 'gateway', 'url' => 'https://desktop.gemeente.nl/']]);
		$links = $this->createMock(TileLinkValidator::class);
		$links->expects($this->once())->method('check')
			->with('remote-desktop', '', ['remote' => ['mode' => 'gateway', 'url' => 'https://desktop.gemeente.nl/']])
			->willReturn('https://desktop.gemeente.nl/');

		(new TileUpdater(links: $links))->applyTileUpdates(placement: $placement, data: ['tileTitle' => 'Werkplek']);

		$this->assertSame('https://desktop.gemeente.nl/', $placement->getTileLinkValue());
	}

	/**
	 * Without a validator a launch type is refused rather than stored unchecked.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/tasks.md#task-2
	 */
	public function testALaunchTypeWithoutAValidatorIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		(new TileUpdater())->applyTileUpdates(placement: new WidgetPlacement(), data: ['tileLinkType' => 'program', 'tileLinkValue' => 'ms-word:x']);
	}

	/**
	 * Other link types are not checked and keep their value.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/tasks.md#task-2
	 */
	public function testOtherLinkTypesAreNotChecked(): void {
		$links = $this->createMock(TileLinkValidator::class);
		$links->expects($this->never())->method('check');
		$placement = new WidgetPlacement();

		(new TileUpdater(links: $links))->applyTileConfig(placement: $placement, tileData: ['linkType' => 'url', 'linkVal' => 'https://wiki.example.org']);

		$this->assertSame('https://wiki.example.org', $placement->getTileLinkValue());
	}

	/**
	 * An office "New ..." tile keeps its `create` link type and creator id
	 * (integrations-office-tiles REQ-OFT-002).
	 */
	public function testACreateTileKeepsItsLinkTypeAndCreator(): void {
		$placement = new WidgetPlacement();
		$updater   = new TileUpdater();

		$updater->applyTileConfig(
			placement: $placement,
			tileData: ['title' => 'New document', 'linkType' => 'create', 'linkVal' => 'richdocuments:.docx']
		);

		$this->assertSame('create', $placement->getTileLinkType());
		$this->assertSame('richdocuments:.docx', $placement->getTileLinkValue());

		$updater->applyTileUpdates(placement: $placement, data: ['tileLinkValue' => 'onlyoffice:.xlsx']);

		$this->assertSame('create', $placement->getTileLinkType());
		$this->assertSame('onlyoffice:.xlsx', $placement->getTileLinkValue());
	}

	/**
	 * The office-network address takes http, https and paths on this instance, and an empty value clears it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-internal-address/specs/tiles/spec.md#requirement-a-tile-can-hold-an-office-network-address-req-tia-002
	 */
	public function testAnOfficeNetworkAddressInTheAllowedFormsIsKept(): void {
		$placement = new WidgetPlacement();
		$updater = new TileUpdater();

		foreach (['http://zaken.intern', 'https://zaken.gemeente.nl/start?x=1', '/apps/files', '', null] as $url) {
			$updater->applyTileUpdates(placement: $placement, data: ['content' => ['internalUrl' => $url]]);
		}

		$this->addToAssertionCount(1);
	}

	/**
	 * Any other office-network address is refused before the placement is saved.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-internal-address/specs/tiles/spec.md#requirement-a-tile-can-hold-an-office-network-address-req-tia-002
	 */
	public function testAnyOtherOfficeNetworkAddressIsRefused(): void {
		$updater = new TileUpdater();

		foreach (['javascript:alert(1)', 'data:text/html,x', '//evil.example', 'ftp://zaken.intern', 'zaken.intern', 'http://', "/apps/files\n", 42] as $url) {
			try {
				$updater->applyTileUpdates(placement: new WidgetPlacement(), data: ['content' => ['internalUrl' => $url]]);
				$this->fail('The address ' . var_export($url, true) . ' was accepted.');
			} catch (\InvalidArgumentException $e) {
				$this->assertSame('The address on the office network is not a valid address', $e->getMessage());
			}
		}
	}

	/**
	 * A new tile is held to the same office-network address rules as an update.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-internal-address/specs/tiles/spec.md#requirement-a-tile-can-hold-an-office-network-address-req-tia-002
	 */
	public function testANewTileWithAnOfficeNetworkAddressIsChecked(): void {
		$updater = new TileUpdater();

		$placement = new WidgetPlacement();
		$updater->applyTileConfig(placement: $placement, tileData: ['content' => ['internalUrl' => 'https://zaken.intern/start']]);
		$this->assertSame(['internalUrl' => 'https://zaken.intern/start'], $placement->getContentArray());

		foreach (['javascript:alert(1)', '//evil.example', 42] as $url) {
			$placement = new WidgetPlacement();
			try {
				$updater->applyTileConfig(placement: $placement, tileData: ['content' => ['internalUrl' => $url]]);
				$this->fail('The address ' . var_export($url, true) . ' was accepted on create.');
			} catch (\InvalidArgumentException $e) {
				$this->assertSame('The address on the office network is not a valid address', $e->getMessage());
				$this->assertNull($placement->getContent());
			}
		}
	}

	/**
	 * A new tile stores each link target in its content; none leaves content alone.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-open-behaviour/specs/tiles/spec.md
	 */
	public function testApplyTileConfigStoresTheLinkTarget(): void {
		$stored = [];
		foreach (['same-tab', 'new-tab', 'side-panel', null, ''] as $target) {
			$placement = new WidgetPlacement();
			(new TileUpdater())->applyTileConfig(placement: $placement, tileData: ['title' => 'T', 'linkTarget' => $target]);
			$stored[] = $placement->getContentArray();
		}

		$this->assertSame(
			[['linkTarget' => 'same-tab'], ['linkTarget' => 'new-tab'], ['linkTarget' => 'side-panel'], [], []],
			$stored
		);
	}

	/**
	 * An unknown link target on create is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-open-behaviour/specs/tiles/spec.md
	 */
	public function testApplyTileConfigRefusesAnUnknownLinkTarget(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('linkTarget must be one of same-tab, new-tab, side-panel');

		(new TileUpdater())->applyTileConfig(placement: new WidgetPlacement(), tileData: ['linkTarget' => '_blank']);
	}

	/**
	 * On update a valid or absent content.linkTarget passes; any other value is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-open-behaviour/specs/tiles/spec.md
	 */
	public function testApplyTileUpdatesChecksTheContentLinkTarget(): void {
		$updater = new TileUpdater();
		$placement = new WidgetPlacement();
		$updater->applyTileUpdates(placement: $placement, data: ['content' => ['linkTarget' => 'side-panel', 'healthPing' => []]]);
		$updater->applyTileUpdates(placement: $placement, data: ['content' => ['linkTarget' => null]]);
		$updater->applyTileUpdates(placement: $placement, data: ['content' => ['healthPing' => []]]);

		$refused = [];
		foreach (['popup', 1, ['side-panel']] as $bad) {
			try {
				$updater->applyTileUpdates(placement: $placement, data: ['content' => ['linkTarget' => $bad]]);
				$refused[] = false;
			} catch (\InvalidArgumentException $e) {
				$refused[] = $e->getMessage();
			}
		}

		$this->assertSame(array_fill(0, 3, 'content.linkTarget must be one of same-tab, new-tab, side-panel'), $refused);
	}
	/**
	 * A content link tile: a `tile` widget that keeps its link in content.
	 *
	 * @param array<string, mixed> $content The content.
	 *
	 * @return WidgetPlacement
	 */
	private static function contentTile(array $content): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setWidgetId('tile');
		$placement->setContentArray($content);
		return $placement;
	}

	/**
	 * A new `tile` widget's launch link in content is checked and the checked value stored in content.
	 *
	 * @spec openspec/specs/tiles/spec.md#requirement-req-tile-placement-inline-content-placement-model-promoted-to-canonical
	 *
	 * @return void
	 */
	public function testANewContentTileHasItsLaunchLinkChecked(): void {
		$content = [
			'mode'      => 'link',
			'linkType'  => 'sso',
			'linkValue' => 'https://typed.example/',
			'sso'       => ['template' => 'entra', 'appId' => 'a1b2c3'],
		];
		$links = $this->createMock(originalClassName: TileLinkValidator::class);
		$links->expects($this->once())->method('check')
			->with('sso', 'https://typed.example/', $content)
			->willReturn('https://launcher.myapps.microsoft.com/api/signin/a1b2c3');
		$placement = self::contentTile(content: $content);

		(new TileUpdater(links: $links))->checkTileWidget(placement: $placement);

		$this->assertSame(expected: 'https://launcher.myapps.microsoft.com/api/signin/a1b2c3', actual: $placement->getContentArray()['linkValue']);
		$this->assertNull(actual: $placement->getTileLinkValue());
	}

	/**
	 * A content tile's office-network address and link target are refused like on the tile route.
	 *
	 * @spec openspec/specs/tiles/spec.md#requirement-req-tile-placement-inline-content-placement-model-promoted-to-canonical
	 *
	 * @return void
	 */
	public function testANewContentTileRefusesABadAddressOrLinkTarget(): void {
		$refused = 0;
		foreach ([['internalUrl' => 'javascript:alert(1)'], ['linkTarget' => 'popup']] as $bad) {
			try {
				$tile = self::contentTile(content: ['mode' => 'link', 'linkType' => 'url', 'linkValue' => 'https://w.test'] + $bad);
				(new TileUpdater())->checkTileWidget(placement: $tile);
			} catch (InvalidArgumentException) {
				$refused++;
			}
		}

		$this->assertSame(expected: 2, actual: $refused);
	}

	/**
	 * A plain url content tile, an app-mode tile and other widgets pass unchanged and need no validator.
	 *
	 * @spec openspec/specs/tiles/spec.md#requirement-req-tile-placement-inline-content-placement-model-promoted-to-canonical
	 *
	 * @return void
	 */
	public function testOtherWidgetsAndPlainContentTilesAreLeftAlone(): void {
		$updater = new TileUpdater();
		$url = self::contentTile(content: ['mode' => 'link', 'title' => 'Wiki', 'linkType' => 'url', 'linkValue' => 'https://w.test']);
		$app = self::contentTile(content: ['mode' => 'app', 'appId' => 'files', 'linkType' => 'program', 'internalUrl' => 'javascript:x']);
		$other = new WidgetPlacement();
		$other->setWidgetId('notes');
		$other->setContentArray(['internalUrl' => 'javascript:x', 'linkType' => 'program']);

		foreach ([$url, $app, $other] as $placement) {
			$updater->checkTileWidget(placement: $placement);
		}

		$this->assertSame(expected: 'https://w.test', actual: $url->getContentArray()['linkValue']);
		$this->assertSame(expected: 'javascript:x', actual: $other->getContentArray()['internalUrl']);
	}

	/**
	 * Updating a content launch tile checks its content, not the empty columns.
	 *
	 * @spec openspec/specs/tiles/spec.md#requirement-req-tile-placement-inline-content-placement-model-promoted-to-canonical
	 *
	 * @return void
	 */
	public function testAnUpdateOfAContentLaunchTileChecksItsContent(): void {
		$content = [
			'mode'      => 'link',
			'linkType'  => 'remote-desktop',
			'linkValue' => '',
			'remote'    => ['mode' => 'gateway', 'url' => 'https://desktop.gemeente.nl/'],
		];
		$links = $this->createMock(originalClassName: TileLinkValidator::class);
		$links->expects($this->once())->method('check')
			->with('remote-desktop', '', $content)
			->willReturn('https://desktop.gemeente.nl/');
		$placement = self::contentTile(content: $content);

		(new TileUpdater(links: $links))->applyTileUpdates(placement: $placement, data: []);

		$this->assertSame(expected: 'https://desktop.gemeente.nl/', actual: $placement->getContentArray()['linkValue']);
		$this->assertNull(actual: $placement->getTileLinkType());
	}

	/**
	 * Without a validator a content launch tile is refused rather than stored unchecked.
	 *
	 * @spec openspec/specs/tiles/spec.md#requirement-req-tile-placement-inline-content-placement-model-promoted-to-canonical
	 *
	 * @return void
	 */
	public function testAContentLaunchTileWithoutAValidatorIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		(new TileUpdater())->checkTileWidget(placement: self::contentTile(content: ['linkType' => 'program', 'linkValue' => 'ms-word:x']));
	}
}
