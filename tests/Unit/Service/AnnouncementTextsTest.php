<?php

/**
 * AnnouncementTextsTest
 *
 * An announcement's title and text per language (announcement-texts-per-language,
 * REQ-ATL-001..004): storage beside the columns, the primary language, and the
 * reader's language on every server path.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/announcement-texts-per-language/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Db\AnnouncementMapper;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Migration\Version002028Date20261201080000;
use OCA\LaunchPad\Notification\Notifier;
use OCA\LaunchPad\Service\AnnouncementInput;
use OCA\LaunchPad\Support\AnnouncementCategoryTexts;
use OCA\LaunchPad\Support\AnnouncementTexts;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AnnouncementTexts, AnnouncementInput's language handling and the
 * notification titles.
 */
class AnnouncementTextsTest extends TestCase {
	/**
	 * An announcement with primary language `en`, written through the input.
	 *
	 * @param array<string, mixed> $input The fields.
	 *
	 * @return Announcement The announcement.
	 */
	private function written(array $input): Announcement {
		$announcement = new Announcement();
		$announcement->setLanguage('en');
		(new AnnouncementInput())->apply(announcement: $announcement, input: $input);
		return $announcement;
	}//end written()

	/**
	 * REQ-ATL-002 round trip: the column keeps the primary, the whole map sits
	 * beside it and the manager API returns the map as sent.
	 *
	 * @return void
	 */
	public function testAMapIsStoredBesideThePrimaryColumn(): void {
		$map          = ['en' => 'Case system maintenance', 'nl' => 'Onderhoud zaaksysteem'];
		$announcement = $this->written(input: ['title' => $map, 'body' => 'Saturday morning.']);

		self::assertSame(expected: 'Case system maintenance', actual: $announcement->getTitle());
		self::assertSame(expected: ['title' => $map], actual: json_decode((string)$announcement->getTextTranslations(), true));
		$json = $announcement->jsonSerialize();
		self::assertSame(expected: $map, actual: $json['title']);
		self::assertSame(expected: 'Saturday morning.', actual: $json['body']);
		self::assertSame(expected: 'en', actual: $json['language']);
		self::assertSame(expected: ['en', 'nl'], actual: $json['languages']);
	}//end testAMapIsStoredBesideThePrimaryColumn()

	/**
	 * A plain string and a map with only the primary stay plain.
	 *
	 * @return void
	 */
	public function testAPlainTextAndAPrimaryOnlyMapStayPlain(): void {
		$announcement = $this->written(input: ['title' => ['en' => 'Maintenance'], 'body' => 'Plain text.']);

		self::assertSame(expected: 'Maintenance', actual: $announcement->jsonSerialize()['title']);
		self::assertSame(expected: 'Plain text.', actual: $announcement->jsonSerialize()['body']);
		self::assertNull(actual: $announcement->getTextTranslations());
	}//end testAPlainTextAndAPrimaryOnlyMapStayPlain()

	/**
	 * A map on a field that is not translatable, and a map without the
	 * primary title, are refused (REQ-ATL-001, REQ-ATL-002).
	 *
	 * @return void
	 */
	public function testAStrayMapAndAMissingPrimaryTitleAreRefused(): void {
		foreach ([
			['title' => 'News', 'category' => ['en' => 'Information', 'nl' => 'Informatie']],
			['title' => ['nl' => 'Onderhoud']],
			['title' => 'News', 'language' => 'not a code'],
		] as $input) {
			try {
				$this->written(input: $input);
				self::fail(message: 'Accepted ' . json_encode($input));
			} catch (InvalidArgumentException $e) {
				self::assertNotSame(expected: '', actual: $e->getMessage());
			}
		}

		try {
			$this->written(input: ['title' => 'News', 'category' => ['en' => 'Information', 'nl' => 'Informatie']]);
		} catch (InvalidArgumentException $e) {
			self::assertStringStartsWith(prefix: 'category', string: $e->getMessage());
		}
	}//end testAStrayMapAndAMissingPrimaryTitleAreRefused()

	/**
	 * REQ-ATL-003 Make English primary: the column takes the English value,
	 * the map keeps both, the language changes; no text changes language.
	 *
	 * @return void
	 */
	public function testMakingAnotherLanguagePrimarySwapsTheColumn(): void {
		$announcement = new Announcement();
		$announcement->setLanguage('nl');
		$input = new AnnouncementInput();
		$input->apply(announcement: $announcement, input: ['title' => ['nl' => 'Onderhoud', 'en' => 'Maintenance']]);
		self::assertSame(expected: 'Onderhoud', actual: $announcement->getTitle());

		$input->apply(announcement: $announcement, input: ['language' => 'en']);

		self::assertSame(expected: 'Maintenance', actual: $announcement->getTitle());
		self::assertSame(expected: 'en', actual: $announcement->getLanguage());
		self::assertSame(expected: ['nl' => 'Onderhoud', 'en' => 'Maintenance'], actual: $announcement->jsonSerialize()['title']);
	}//end testMakingAnotherLanguagePrimarySwapsTheColumn()

	/**
	 * REQ-ATL-003: a plain title means the announcement's own language, so a
	 * reader in another language gets it as the primary's value.
	 *
	 * @return void
	 */
	public function testAPlainTextKeepsItsLanguage(): void {
		$announcement = new Announcement();
		$announcement->setLanguage('nl');
		$announcement->setTitle('Onderhoud');

		$payload = AnnouncementTexts::forReader(announcement: $announcement, language: 'en');

		self::assertSame(expected: 'Onderhoud', actual: $payload['title']);
		self::assertSame(expected: 'nl', actual: $payload['language']);
		self::assertTrue(condition: $payload['isFallback']);
	}//end testAPlainTextKeepsItsLanguage()

	/**
	 * REQ-ATL-004: each field falls back on its own, and the reader's payload
	 * holds no other language.
	 *
	 * @return void
	 */
	public function testAReaderGetsTheirLanguageFieldByField(): void {
		$announcement = $this->written(input: [
			'title' => ['en' => 'New way of working', 'nl' => 'Nieuwe werkwijze'],
			'body'  => 'Register every request.',
		]);

		$dutch = AnnouncementTexts::forReader(announcement: $announcement, language: 'nl_NL');
		self::assertSame(expected: 'Nieuwe werkwijze', actual: $dutch['title']);
		self::assertSame(expected: 'Register every request.', actual: $dutch['body']);
		self::assertSame(expected: 'nl', actual: $dutch['language']);
		self::assertTrue(condition: $dutch['isFallback']);
		self::assertArrayNotHasKey(key: 'languages', array: $dutch);

		$german = AnnouncementTexts::forReader(announcement: $announcement, language: 'de');
		self::assertSame(expected: 'New way of working', actual: $german['title']);
		self::assertStringNotContainsString(needle: 'Nieuwe', haystack: (string)json_encode($german));

		$english = AnnouncementTexts::forReader(announcement: $announcement, language: 'en');
		self::assertFalse(condition: $english['isFallback']);
	}//end testAReaderGetsTheirLanguageFieldByField()

	/**
	 * REQ-ATL-007: a reader sees the category's name in their language while the column stays the key; an edit
	 * keeps the names, and a renamed category shows as written instead of a stale name.
	 *
	 * @return void
	 */
	public function testTheCategoryReadsInTheReadersLanguage(): void {
		$title        = ['en' => 'New work instruction', 'nl' => 'Nieuwe werkinstructie'];
		$announcement = $this->written(input: ['title' => $title, 'category' => 'Handelsregister']);
		AnnouncementTexts::writeCategoryNames(announcement: $announcement, names: ['nl' => 'Handelsregister', 'en' => 'Trade register']);

		$english = AnnouncementTexts::forReader(announcement: $announcement, language: 'en_GB');
		self::assertSame(expected: 'Trade register', actual: $english['categoryLabel']);
		self::assertSame(expected: 'Handelsregister', actual: $english['category']);
		self::assertSame(expected: 'Nieuwe werkinstructie', actual: AnnouncementTexts::forReader(announcement: $announcement, language: 'nl')['title']);
		self::assertSame(expected: 'Handelsregister', actual: AnnouncementTexts::forReader(announcement: $announcement, language: 'nl')['categoryLabel']);

		$title = ['en' => 'New work instruction 2.3', 'nl' => 'Nieuwe werkinstructie 2.3'];
		(new AnnouncementInput())->apply(announcement: $announcement, input: ['title' => $title]);
		self::assertSame(expected: 'Trade register', actual: AnnouncementCategoryTexts::categoryLabel(announcement: $announcement, language: 'en'));
		self::assertSame(expected: 'New work instruction 2.3', actual: AnnouncementTexts::forReader(announcement: $announcement, language: 'en')['title']);

		(new AnnouncementInput())->apply(announcement: $announcement, input: ['category' => 'Registratie']);
		self::assertSame(expected: 'Registratie', actual: AnnouncementCategoryTexts::categoryLabel(announcement: $announcement, language: 'en'));

		AnnouncementTexts::writeCategoryNames(announcement: $announcement, names: ['nl' => 'Registratie']);
		self::assertSame(expected: ['title'], actual: array_keys((array)json_decode((string)$announcement->getTextTranslations(), true)));
	}//end testTheCategoryReadsInTheReadersLanguage()

	/**
	 * REQ-ATL-004: a reminder names the announcement in the recipient's
	 * language, read by its uuid; the stored title stays when it is gone.
	 *
	 * @return void
	 */
	public function testAReminderNamesTheAnnouncementInTheRecipientsLanguage(): void {
		$announcement = $this->written(input: ['title' => ['en' => 'Maintenance', 'nl' => 'Onderhoud']]);
		$mapper       = $this->createMock(originalClassName: AnnouncementMapper::class);
		$mapper->method('findByUuid')->willReturnCallback(static function (string $uuid) use ($announcement): Announcement {
			if ($uuid !== 'a-1') {
				throw new DoesNotExistException('gone');
			}

			return $announcement;
		});
		// The recipient's language comes with the shipped catalogue: Dutch from l10n/nl.json, English as written.
		$dutch = json_decode(json: (string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), associative: true)['translations'];
		$catalogues = [];
		foreach (['nl' => $dutch, 'en' => []] as $code => $translations) {
			$catalogues[$code] = $this->createMock(originalClassName: IL10N::class);
			$catalogues[$code]->method('t')->willReturnCallback(
				static fn (string $text, array $params = []): string => vsprintf((string)($translations[$text] ?? $text), $params)
			);
		}

		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->method('get')->willReturnCallback(
			static fn (string $app, ?string $lang = null): IL10N => $catalogues[$lang] ?? $catalogues['en']
		);
		$notifier = new Notifier(
			l10nFactory: $factory,
			urlGenerator: $this->createMock(originalClassName: IURLGenerator::class),
			dashboardMapper: $this->createMock(originalClassName: DashboardMapper::class),
			announcements: $mapper
		);

		$subjects = [];
		foreach ([['a-1', 'nl'], ['a-1', 'en'], ['gone', 'nl']] as [$uuid, $language]) {
			$notification = $this->createMock(originalClassName: INotification::class);
			$notification->method('getApp')->willReturn('launchpad');
			$notification->method('getSubject')->willReturn('announcement_reminder');
			$notification->method('getObjectId')->willReturn($uuid);
			$notification->method('getSubjectParameters')->willReturn(['Maintenance (as sent)']);
			$notification->method('setParsedSubject')->willReturnCallback(static function (string $subject) use (&$subjects, $notification): INotification {
				$subjects[] = $subject;
				return $notification;
			});
			$notifier->prepare(notification: $notification, languageCode: $language);
		}

		self::assertSame(
			expected: [
				'Bevestig dat je dit hebt gelezen: Onderhoud',
				'Please confirm you have read: Maintenance',
				'Bevestig dat je dit hebt gelezen: Maintenance (as sent)',
			],
			actual: $subjects
		);
	}//end testAReminderNamesTheAnnouncementInTheRecipientsLanguage()

	/**
	 * The migration pins existing announcements to the instance default,
	 * `en` without one.
	 *
	 * @return void
	 */
	public function testTheMigrationPinsTheInstanceDefault(): void {
		foreach (['nl_NL' => 'nl', '' => 'en', 'de' => 'de'] as $configured => $expected) {
			$config = $this->createMock(originalClassName: IConfig::class);
			$config->method('getSystemValueString')->with('default_language', '')->willReturn($configured);
			self::assertSame(expected: $expected, actual: Version002028Date20261201080000::instanceLanguage(config: $config));
		}
	}//end testTheMigrationPinsTheInstanceDefault()

	/**
	 * No value is an empty map; a list that is not a language map is refused, naming the field.
	 *
	 * @return void
	 */
	public function testTextMapOfNothingAndOfAList(): void {
		$this->assertSame(expected: [], actual: AnnouncementTexts::textMap(value: null, field: 'title', primary: 'en'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('body must be a text or a map from language code to text');
		AnnouncementTexts::textMap(value: ['one', 'two'], field: 'body', primary: 'en');
	}//end testTextMapOfNothingAndOfAList()
}//end class
