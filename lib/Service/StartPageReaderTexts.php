<?php

/**
 * StartPageReaderTexts
 *
 * The organisation's start page in the reader's language. The app creates it
 * once, named in the instance's language, and stores no translation of it, so
 * a reader in another language would read the instance's "Today"
 * (REQ-DASH-045).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-language-content/spec.md#requirement-req-dash-045-the-dashboard-list-names-each-dashboard-in-the-readers-language
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\Dashboard;
use OCP\L10N\IFactory;

/**
 * The start page's name and description in the reader's language, while they
 * are still the texts the app wrote.
 *
 * @spec openspec/specs/dashboard-language-content/spec.md#requirement-req-dash-045-the-dashboard-list-names-each-dashboard-in-the-readers-language
 *
 * @SuppressWarnings(PHPMD.StaticAccess) StartPageWidgetSeeds::isStartPage is a pure function of its argument.
 */
class StartPageReaderTexts {
	/**
	 * The description DashboardService::createStartPage() gives the start page.
	 */
	public const DESCRIPTION = 'The dashboard everyone starts on. Edit it to change what your whole organisation sees.';

	/**
	 * The description a reader who may not change the start page gets in
	 * its place: no call to edit what they cannot edit (#3445).
	 */
	public const READER_DESCRIPTION = 'The dashboard everyone starts on.';

	/**
	 * The texts StartPageWidgetSeeds writes into the start page's widgets, in
	 * the English source form. A reader gets each in their language while the
	 * widget still holds it, in English or in the instance language.
	 *
	 * @var list<string>
	 */
	public const SEEDED_TEXTS = [
		'Today',
		'First thing today',
		'At work today',
		'Calendar and where you left off',
		'Mail, calendar and where you left off',
		'Unread mail',
		'Calendar today',
		'Pick up where you left off',
		'News and colleagues',
		'The organisation\'s news and who works here',
		'News',
		'Find a colleague',
	];

	/**
	 * The placement texts a seeded text can sit in: the column title and the
	 * content's title and description.
	 *
	 * @var list<string>
	 */
	private const CONTENT_FIELDS = ['title', 'description'];

	/**
	 * Constructor.
	 *
	 * @param IFactory|null $l10nFactory The reader's Nextcloud language; without it nothing is translated.
	 */
	public function __construct(
		private readonly ?IFactory $l10nFactory,
	) {
	}//end __construct()

	/**
	 * The start page's names in the reader's language, by UUID.
	 *
	 * @param list<array{dashboard: Dashboard, source: string}> $items The visible entries.
	 *
	 * @return array<string, string> The start page's name by UUID, or nothing.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md#requirement-req-dash-045-the-dashboard-list-names-each-dashboard-in-the-readers-language
	 */
	public function names(array $items): array {
		$names = [];
		foreach ($items as $entry) {
			$name = $this->forReader(dashboard: $entry['dashboard'], mayChange: false)['name'] ?? null;
			if ($name !== null) {
				$names[(string)$entry['dashboard']->getUuid()] = $name;
			}
		}

		return $names;
	}//end names()

	/**
	 * The start page's name and description in the reader's language, each
	 * only while it is still the text the app wrote (in English or in the
	 * reader's language). Someone who may change the dashboard gets nothing,
	 * so a save does not write the translation over the stored texts.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param bool      $mayChange Whether the caller may change it.
	 *
	 * @return array<string, string> `name` and/or `description`, empty for any other dashboard.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md#requirement-req-dash-045-the-dashboard-list-names-each-dashboard-in-the-readers-language
	 */
	public function forReader(Dashboard $dashboard, bool $mayChange): array {
		if ($mayChange === true || $this->l10nFactory === null || $this->isStartPage(dashboard: $dashboard) === false) {
			return [];
		}

		$l10n  = $this->l10nFactory->get(app: Application::APP_ID);
		$texts = [
			'name'        => ['Today', $l10n->t('Today'), $dashboard->getName()],
			'description' => [self::DESCRIPTION, $l10n->t(self::DESCRIPTION), $dashboard->getDescription()],
		];
		$shown = [
			'name'        => $l10n->t('Today'),
			'description' => $l10n->t(self::READER_DESCRIPTION),
		];
		$out   = [];
		foreach ($texts as $field => [$source, $translated, $current]) {
			if ($current === $source || $current === $translated) {
				$out[$field] = $shown[$field];
			}
		}

		return $out;
	}//end forReader()

	/**
	 * The start page's serialised placements with every text the app seeded
	 * in the reader's language, each only while it is still the seeded text
	 * (in English or in the instance language), so an administrator's own
	 * title wins. Someone who may change the dashboard gets them as stored,
	 * so a save does not write the translation over them.
	 *
	 * @param Dashboard                        $dashboard  The dashboard.
	 * @param list<array<string, mixed>>       $placements The serialised placements.
	 * @param bool                             $mayChange  Whether the caller may change it.
	 *
	 * @return list<array<string, mixed>> The placements, translated for a reader of the start page.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md#requirement-req-dash-045-the-dashboard-list-names-each-dashboard-in-the-readers-language
	 */
	public function placementsForReader(Dashboard $dashboard, array $placements, bool $mayChange): array {
		if ($mayChange === true || $this->l10nFactory === null || $this->isStartPage(dashboard: $dashboard) === false) {
			return $placements;
		}

		$texts = $this->seededTexts();
		foreach ($placements as $index => $placement) {
			if (is_array($placement) === true) {
				$placements[$index] = self::translated(placement: $placement, texts: $texts);
			}
		}

		return $placements;
	}//end placementsForReader()

	/**
	 * One serialised placement with each seeded text it still holds (its
	 * column title, its content's title and description) in the reader's
	 * language.
	 *
	 * @param array<string, mixed>  $placement The serialised placement.
	 * @param array<string, string> $texts     Stored seeded text => the reader's text.
	 *
	 * @return array<string, mixed> The placement.
	 */
	private static function translated(array $placement, array $texts): array {
		$title = $placement['customTitle'] ?? null;
		if (is_string($title) === true && isset($texts[$title]) === true) {
			$placement['customTitle'] = $texts[$title];
		}

		$content = $placement['content'] ?? null;
		if (is_array($content) === false) {
			return $placement;
		}

		foreach (self::CONTENT_FIELDS as $field) {
			$value = $content[$field] ?? null;
			if (is_string($value) === true && isset($texts[$value]) === true) {
				$placement['content'][$field] = $texts[$value];
			}
		}

		return $placement;
	}//end translated()

	/**
	 * Every seeded text as the seed may have stored it (English or the
	 * instance language), mapped to the reader's language.
	 *
	 * @return array<string, string> Stored text => the reader's text.
	 */
	private function seededTexts(): array {
		$reader   = $this->l10nFactory->get(app: Application::APP_ID);
		$instance = $this->l10nFactory->get(
			app: Application::APP_ID,
			lang: $this->l10nFactory->findGenericLanguage(appId: Application::APP_ID)
		);
		$texts    = [];
		foreach (self::SEEDED_TEXTS as $source) {
			$shown = $reader->t($source);
			$texts[$source] = $shown;
			$texts[$instance->t($source)] = $shown;
		}

		return $texts;
	}//end seededTexts()

	/**
	 * Whether a dashboard is the start page the app creates.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return bool True for the `default` group's start page.
	 */
	private function isStartPage(Dashboard $dashboard): bool {
		return $dashboard->getSlug() === StartPageWidgetSeeds::SLUG
			&& $dashboard->getGroupId() === Dashboard::DEFAULT_GROUP_ID;
	}//end isStartPage()
}//end class
