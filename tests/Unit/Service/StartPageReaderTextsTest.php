<?php

/**
 * StartPageReaderTexts test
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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\StartPageReaderTexts;
use OCA\LaunchPad\Service\StartPageWidgetSeeds;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The start page reads in the reader's language until someone edits its texts.
 *
 * @spec openspec/specs/dashboard-language-content/spec.md#requirement-req-dash-045-the-dashboard-list-names-each-dashboard-in-the-readers-language
 */
#[CoversClass(StartPageReaderTexts::class)]
#[UsesClass(Dashboard::class)]
#[UsesClass(StartPageWidgetSeeds::class)]
class StartPageReaderTextsTest extends TestCase {

	/**
	 * A reader's language prefixes each text with "R:", the instance's with "I:".
	 *
	 * @return StartPageReaderTexts The class under test.
	 */
	private function texts(): StartPageReaderTexts {
		$reader = $this->createStub(IL10N::class);
		$reader->method('t')->willReturnCallback(static fn (string $text): string => 'R:' . $text);
		$instance = $this->createStub(IL10N::class);
		$instance->method('t')->willReturnCallback(static fn (string $text): string => 'I:' . $text);

		$factory = $this->createStub(IFactory::class);
		$factory->method('findGenericLanguage')->willReturn('de');
		$factory->method('get')->willReturnCallback(
			static function (string $app, ?string $lang = null) use ($reader, $instance): IL10N {
				if ($lang === null) {
					return $reader;
				}

				return $instance;
			}
		);

		return new StartPageReaderTexts(l10nFactory: $factory);
	}//end texts()

	/**
	 * A dashboard, the app's start page or not.
	 *
	 * @param bool        $start       Whether it is the start page.
	 * @param string|null $name        Its name.
	 * @param string|null $description Its description.
	 *
	 * @return Dashboard The dashboard.
	 */
	private function dashboard(bool $start, ?string $name = 'Today', ?string $description = StartPageReaderTexts::DESCRIPTION): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setUuid('uuid-other');
		$dashboard->setSlug('team');
		if ($start === true) {
			$dashboard->setUuid('uuid-start');
			$dashboard->setSlug(StartPageWidgetSeeds::SLUG);
		}

		$dashboard->setGroupId(Dashboard::DEFAULT_GROUP_ID);
		$dashboard->setName($name);
		$dashboard->setDescription($description);

		return $dashboard;
	}//end dashboard()

	/**
	 * A reader gets the seeded name and the read-only description translated.
	 *
	 * @return void
	 */
	public function testReaderGetsTranslatedNameAndDescription(): void {
		$out = $this->texts()->forReader(dashboard: $this->dashboard(start: true), mayChange: false);

		self::assertSame(
			['name' => 'R:Today', 'description' => 'R:' . StartPageReaderTexts::READER_DESCRIPTION],
			$out
		);
	}//end testReaderGetsTranslatedNameAndDescription()

	/**
	 * The instance-language form of a seeded text counts as still seeded.
	 *
	 * @return void
	 */
	public function testInstanceLanguageTextCountsAsSeeded(): void {
		// The reader's own translation equals the stored text: a Dutch instance stored it translated.
		$out = $this->texts()->forReader(
			dashboard: $this->dashboard(start: true, name: 'R:Today', description: 'R:' . StartPageReaderTexts::DESCRIPTION),
			mayChange: false
		);

		self::assertArrayHasKey('name', $out);
		self::assertArrayHasKey('description', $out);
	}//end testInstanceLanguageTextCountsAsSeeded()

	/**
	 * An administrator's own name wins over the translation, field by field.
	 *
	 * @return void
	 */
	public function testEditedTextIsLeftAlone(): void {
		$out = $this->texts()->forReader(
			dashboard: $this->dashboard(start: true, name: 'Welcome home'),
			mayChange: false
		);

		self::assertArrayNotHasKey('name', $out);
		self::assertSame('R:' . StartPageReaderTexts::READER_DESCRIPTION, $out['description']);
	}//end testEditedTextIsLeftAlone()

	/**
	 * Whoever may change the dashboard, another dashboard, or no factory gets nothing.
	 *
	 * @return void
	 */
	public function testNothingForEditorsOtherDashboardsOrNoFactory(): void {
		$texts = $this->texts();
		self::assertSame([], $texts->forReader(dashboard: $this->dashboard(start: true), mayChange: true));
		self::assertSame([], $texts->forReader(dashboard: $this->dashboard(start: false), mayChange: false));

		$none = new StartPageReaderTexts(l10nFactory: null);
		self::assertSame([], $none->forReader(dashboard: $this->dashboard(start: true), mayChange: false));
	}//end testNothingForEditorsOtherDashboardsOrNoFactory()

	/**
	 * The list names only the start page, keyed by UUID.
	 *
	 * @return void
	 */
	public function testNamesListsOnlyTheStartPage(): void {
		$items = [
			['dashboard' => $this->dashboard(start: true), 'source' => 'default'],
			['dashboard' => $this->dashboard(start: false), 'source' => 'default'],
		];

		self::assertSame(['uuid-start' => 'R:Today'], $this->texts()->names(items: $items));
	}//end testNamesListsOnlyTheStartPage()

	/**
	 * Seeded placement texts are translated; an edited title and non-array entries stay.
	 *
	 * @return void
	 */
	public function testPlacementsAreTranslatedWhileSeeded(): void {
		$placements = [
			['customTitle' => 'Unread mail', 'content' => ['title' => 'News', 'description' => 'Own words']],
			['customTitle' => 'I:Calendar today', 'content' => 'plain'],
			['customTitle' => 'My title'],
			'not-a-placement',
		];

		$out = $this->texts()->placementsForReader(
			dashboard: $this->dashboard(start: true),
			placements: $placements,
			mayChange: false
		);

		self::assertSame('R:Unread mail', $out[0]['customTitle']);
		self::assertSame('R:News', $out[0]['content']['title']);
		self::assertSame('Own words', $out[0]['content']['description']);
		self::assertSame('R:Calendar today', $out[1]['customTitle']);
		self::assertSame('plain', $out[1]['content']);
		self::assertSame('My title', $out[2]['customTitle']);
		self::assertSame('not-a-placement', $out[3]);
	}//end testPlacementsAreTranslatedWhileSeeded()

	/**
	 * Editors and other dashboards get their placements as stored.
	 *
	 * @return void
	 */
	public function testPlacementsUntouchedForEditors(): void {
		$placements = [['customTitle' => 'Unread mail']];
		$texts      = $this->texts();

		self::assertSame($placements, $texts->placementsForReader(dashboard: $this->dashboard(start: true), placements: $placements, mayChange: true));
		self::assertSame($placements, $texts->placementsForReader(dashboard: $this->dashboard(start: false), placements: $placements, mayChange: false));
	}//end testPlacementsUntouchedForEditors()
}//end class
