<?php

/**
 * DemoSeedService
 *
 * Loads the LaunchPad demo environment: the users, groups, app catalogue,
 * announcements, team folder and dashboards that reproduce every LaunchPad
 * board on identity.conduction.nl/screens. The seed is data, in
 * `data/demo-seed/<id>.json`; this service writes it. It extends the demo
 * showcases (same placement hydrator, same rule for which widget types can
 * render, same catalogue seed), but where a showcase is one dashboard for
 * everyone, the seed sets up a whole cast of people with their own and
 * shared dashboards.
 *
 * Idempotent: users, groups, catalogue entries and announcements are
 * matched by id, name or UUID and brought to the seeded values, and every
 * dashboard has a fixed UUID whose placements and shares are replaced.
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
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Support\WidgetTexts;
use OCP\App\IAppManager;
use RuntimeException;

/**
 * Load the LaunchPad demo environment.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) WidgetTexts' language-code helpers and DemoSeedFolder are pure static functions.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
class DemoSeedService {
	/**
	 * The password a demo user gets when the seed creates it and the seed
	 * names no `defaultPassword` of its own. Demo only; documented in
	 * docs/features/demo-seed.md.
	 *
	 * @var string
	 */
	public const DEFAULT_PASSWORD = 'Zuiddrecht-demo-2026!';

	/**
	 * Constructor.
	 *
	 * @param DemoSeedParts        $parts      Accounts, dashboards, the first visit and the team folder.
	 * @param DemoSeedContent      $content    App catalogue, announcements and allowed sites.
	 * @param DemoShowcasesService $showcases  Which widget types render; the bundled showcases.
	 * @param IAppManager          $appManager Which apps are enabled.
	 * @param DemoSeedPublishing   $publishing Administrator settings, the public start page and kiosk playlists.
	 */
	public function __construct(
		private readonly DemoSeedParts $parts,
		private readonly DemoSeedContent $content,
		private readonly DemoShowcasesService $showcases,
		private readonly IAppManager $appManager,
		private readonly DemoSeedPublishing $publishing,
	) {
	}//end __construct()

	/**
	 * Read and decode a seed definition, in the requested language when the
	 * seed has a translation for it (`<seed>.<lang>.json`), as written otherwise.
	 *
	 * @param string $seedId   The seed id.
	 * @param string $language The language, such as `en` or `en_GB`; '' for the seed as written.
	 *
	 * @return array<string, mixed> The definition.
	 *
	 * @throws InvalidArgumentException When the seed is unknown or unreadable.
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function definition(string $seedId, string $language = ''): array {
		$known = self::knownSeedId(seedId: $seedId);
		if ($known === null) {
			throw new InvalidArgumentException(
				message: 'Unknown demo seed ' . $seedId . '. Known: ' . implode(separator: ', ', array: DemoSeedFolder::seedIds())
			);
		}

		$decoded = self::readJson(path: self::seedDirectory() . $known . '.json');
		if ($decoded === null) {
			throw new InvalidArgumentException(message: 'Demo seed ' . $seedId . ' is missing or not valid JSON');
		}

		$translation = $this->translation(seedId: $seedId, language: $language);
		return (new DemoSeedTranslation())->apply(seed: $decoded, strings: $translation['strings']);
	}//end definition()

	/**
	 * The translation of a seed for a language: the most specific translation
	 * file that exists, or none.
	 *
	 * @param string $seedId   The seed id.
	 * @param string $language The requested language, '' for none.
	 *
	 * @return array{language: string, strings: array<string, string>} The language applied ('' for none) and its texts.
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function translation(string $seedId, string $language): array {
		$known = self::knownSeedId(seedId: $seedId);
		if ($known === null) {
			return ['language' => '', 'strings' => []];
		}

		foreach ((new DemoSeedTranslation())->candidates(language: $language) as $candidate) {
			$decoded = self::readJson(path: self::seedDirectory() . $known . '.' . $candidate . '.json');
			if ($decoded !== null && is_array($decoded['strings'] ?? null) === true) {
				return [
					'language' => $candidate,
					'strings'  => array_map(callback: 'strval', array: $decoded['strings']),
				];
			}
		}

		return ['language' => '', 'strings' => []];
	}//end translation()

	/**
	 * The shipped seed id equal to the given one, taken from the seed folder
	 * itself so no caller's text reaches a file path; null when unknown.
	 *
	 * @param string $seedId The seed id asked for.
	 *
	 * @return string|null The shipped id, or null.
	 */
	private static function knownSeedId(string $seedId): ?string {
		foreach (DemoSeedFolder::seedIds() as $known) {
			if ($known === $seedId) {
				return $known;
			}
		}

		return null;
	}//end knownSeedId()

	/**
	 * The directory that holds the seed files, with a trailing slash.
	 *
	 * @return string The directory.
	 */
	private static function seedDirectory(): string {
		return DemoSeedFolder::directory();
	}//end seedDirectory()

	/**
	 * Decode a JSON file into an array.
	 *
	 * @param string $path The file.
	 *
	 * @return array<string, mixed>|null The decoded array, null when missing or not a JSON object.
	 */
	private static function readJson(string $path): array|null {
		if (is_readable(filename: $path) === false) {
			return null;
		}

		$decoded = json_decode(json: (string)file_get_contents(filename: $path), associative: true);
		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;
	}//end readJson()

	/**
	 * Load a seed in one language.
	 *
	 * @param string $seedId   The seed id.
	 * @param string $password The password for users this run creates, '' for the seed's default password.
	 * @param string $language The language of the texts, '' for the seed as written.
	 *
	 * @return array<string, mixed> What the run did: the language applied,
	 *                              the languages written, created users and
	 *                              groups, and per dashboard its UUID, placed
	 *                              widgets, skipped widget types and fallbacks.
	 *
	 * @throws InvalidArgumentException When the seed is unknown.
	 * @throws RuntimeException         When a user or dashboard cannot be written.
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 * @spec openspec/changes/archive/2026-11-25-people-new-colleagues/specs/people-widget/spec.md#requirement-the-people-widget-can-list-new-colleagues-req-ppl-014
	 */
	public function load(string $seedId, string $password='', string $language=''): array {
		return $this->run(request: ['seedId' => $seedId, 'password' => $password, 'language' => $language], languages: null);
	}//end load()

	/**
	 * Load a seed in every language it ships: widget texts as language maps
	 * and one translation row per language per dashboard (REQ-DEMO-013).
	 *
	 * @param string $seedId   The seed id.
	 * @param string $password The password for users this run creates, '' for the seed's default password.
	 * @param string $language The language of the texts that hold one value, '' for the source language.
	 *
	 * @return array<string, mixed> What the run did, as load() reports it.
	 *
	 * @throws InvalidArgumentException When the seed is unknown.
	 * @throws RuntimeException         When a user or dashboard cannot be written.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
	 */
	public function loadEveryLanguage(string $seedId, string $password='', string $language=''): array {
		$source = self::sourceLanguage(seed: $this->definition(seedId: $seedId));
		$every  = new DemoSeedLanguages(
			source: $source,
			translations: $this->shippedTranslations(seedId: $seedId, source: $source)
		);

		return $this->run(request: ['seedId' => $seedId, 'password' => $password, 'language' => $language], languages: $every);
	}//end loadEveryLanguage()

	/**
	 * Write a seed: in the language applied, and with every language of
	 * `$languages` on the dashboards when given.
	 *
	 * @param array{seedId: string, password: string, language: string} $request   The seed, password ('' for the seed's default) and language asked for.
	 * @param DemoSeedLanguages|null                                   $languages Every language to write on the dashboards, null for the one applied.
	 *
	 * @return array<string, mixed> What the run did.
	 */
	private function run(array $request, ?DemoSeedLanguages $languages): array {
		$run  = $this->prepare(request: $request);
		$seed = $run['seed'];

		$password = $request['password'];
		if ($password === '') {
			$password = self::defaultPasswordOf(seed: $seed);
		}

		$applied = $run['applied']['language'];
		$report  = $this->seedAccounts(seed: $seed, password: $password, language: $applied);

		$report['language'] = self::languageApplied(source: $run['source'], requested: $request['language'], applied: $applied);

		return array_merge(
			$report,
			$this->seedContent(seed: $seed),
			$this->seedTexts(run: $run, languages: $languages),
			$this->seedPublishing(seed: $seed)
		);
	}//end run()

	/**
	 * The seed of a run: as written, the translation applied, and the seed
	 * with that translation's texts.
	 *
	 * @param array{seedId: string, password: string, language: string} $request The seed and language asked for.
	 *
	 * @return array{source: array<string, mixed>, applied: array{language: string, strings: array<string, string>}, seed: array<string, mixed>}
	 *     The seed as written, the translation applied, and the seed with its texts.
	 *
	 * @throws InvalidArgumentException When the seed is unknown.
	 */
	private function prepare(array $request): array {
		$source  = $this->definition(seedId: $request['seedId']);
		$applied = $this->translation(seedId: $request['seedId'], language: $request['language']);

		return [
			'source'  => $source,
			'applied' => $applied,
			'seed'    => (new DemoSeedTranslation())->apply(seed: $source, strings: $applied['strings']),
		];
	}//end prepare()

	/**
	 * Write the seed's app config, catalogue tiles, birthdays, start dates, files and today's calendar.
	 *
	 * @param array<string, mixed> $seed The seed with its texts applied.
	 *
	 * @return array<string, mixed> What was written: catalogue, birthdays, startDates, files and calendar.
	 */
	private function seedContent(array $seed): array {
		$this->content->mergeAppConfig(values: (array)($seed['appConfig'] ?? []));
		$today = gmdate(format: 'Y-m-d');

		return [
			'catalogue'  => $this->content->seedCatalogue(tiles: (array)($seed['tiles'] ?? [])),
			'birthdays'  => $this->parts->accounts->seedBirthdays(entry: (array)($seed['birthdays'] ?? []), today: $today),
			'startDates' => $this->content->seedStartDates(entry: (array)($seed['startDates'] ?? []), today: $today),
			'files'      => $this->parts->files->ensureSafely(definition: $seed['files'] ?? null),
			'calendar'   => ($this->parts->calendar?->seedToday(entry: (array)($seed['calendar'] ?? []), today: $today) ?? []),
		];
	}//end seedContent()

	/**
	 * Write the texts that carry languages: announcements and dashboards.
	 * Every language starts from the source texts; one language from the
	 * texts as applied.
	 *
	 * @param array<string, mixed>   $run       The seed of the run, as prepare() gives it.
	 * @param DemoSeedLanguages|null $languages Every language to write, null for the one applied.
	 *
	 * @psalm-param array{source: array<string, mixed>, applied: array{language: string, strings: array<string, string>}, seed: array} $run
	 *
	 * @return array<string, mixed> What was written: announcements, languages and dashboards.
	 */
	private function seedTexts(array $run, ?DemoSeedLanguages $languages): array {
		$dashboards = $run['source'];
		$display    = $run['applied']['strings'];
		if ($languages === null) {
			$languages  = self::singleLanguage(source: $run['source'], applied: $run['applied']['language']);
			$dashboards = $run['seed'];
			$display    = [];
		}

		// Announcement titles and texts as the dashboards' widget texts: a map of every language, or the one applied (REQ-ATL-005).
		return [
			'announcements' => $this->content->seedAnnouncements(
				entries: (array)($dashboards['announcements'] ?? []),
				languages: $languages,
				display: $display
			),
			'languages'     => $languages->languages(),
			'dashboards'    => $this->seedDashboards(seed: $dashboards, languages: $languages, display: $display),
		];
	}//end seedTexts()

	/**
	 * Write the seed's admin settings, delegations, publishing, first-run
	 * resets and seen tours.
	 *
	 * @param array<string, mixed> $seed The seed with its texts applied.
	 *
	 * @return array<string, mixed> What was written: delegated, published, firstRun and tourSeen.
	 */
	private function seedPublishing(array $seed): array {
		$this->publishing->mergeAdminSettings(values: (array)($seed['adminSettings'] ?? []));

		return [
			'delegated' => $this->publishing->delegateSettings(definition: (array)($seed['delegations'] ?? [])),
			'published' => $this->publish(definition: (array)($seed['publishing'] ?? [])),
			'firstRun'  => $this->resetFirstRunUsers(users: (array)($seed['users'] ?? [])),
			'tourSeen'  => $this->parts->firstRun->markTourSeenForSeed(
				users: (array)($seed['users'] ?? []),
				groups: (array)($seed['groups'] ?? []),
				seedVersion: (string)($seed['walkthroughSeenVersion'] ?? '')
			),
		];
	}//end seedPublishing()

	/**
	 * The language a run is in: the translation applied, or the seed's own
	 * language when that is the one asked for.
	 *
	 * @param array<string, mixed> $source    The seed as written.
	 * @param string               $requested The language asked for, '' for none.
	 * @param string               $applied   The translation applied, '' for none.
	 *
	 * @return string The language, '' when the seed loads as written without being asked in its own language.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
	 */
	private static function languageApplied(array $source, string $requested, string $applied): string {
		$asked = WidgetTexts::baseLanguage(code: $requested);
		if ($applied === '' && $asked !== '' && $asked === self::sourceLanguage(seed: $source)) {
			return $asked;
		}

		return $applied;
	}//end languageApplied()

	/**
	 * The password the seed gives the users it creates: its own
	 * `defaultPassword`, or DEFAULT_PASSWORD when it names none.
	 *
	 * @param array<string, mixed> $seed The seed.
	 *
	 * @return string The password.
	 */
	private static function defaultPasswordOf(array $seed): string {
		$password = (string)($seed['defaultPassword'] ?? '');
		if ($password === '') {
			return self::DEFAULT_PASSWORD;
		}

		return $password;
	}//end defaultPasswordOf()

	/**
	 * The language a seed is written in: its `language` field, `en` without one.
	 *
	 * @param array<string, mixed> $seed The seed as written.
	 *
	 * @return string The base language code.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
	 */
	public static function sourceLanguage(array $seed): string {
		$language = WidgetTexts::baseLanguage(code: $seed['language'] ?? '');
		if ($language === '') {
			return 'en';
		}

		return $language;
	}//end sourceLanguage()

	/**
	 * Every translation a seed ships other than its source language, by base
	 * language code: `<seed>.<lang>.json` with a `strings` map.
	 *
	 * @param string $seedId The seed id.
	 * @param string $source The seed's source language.
	 *
	 * @return array<string, array<string, string>> Per language, each source text and its translation.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
	 */
	public function shippedTranslations(string $seedId, string $source): array {
		$shipped = [];
		foreach ((array)glob(pattern: self::seedDirectory() . $seedId . '.*.json') as $path) {
			$tag      = substr(string: basename(path: (string)$path, suffix: '.json'), offset: strlen(string: $seedId) + 1);
			$language = WidgetTexts::baseLanguage(code: (new DemoSeedTranslation())->candidates(language: $tag)[0] ?? '');
			if ($language === '' || $language === $source || isset($shipped[$language]) === true) {
				continue;
			}

			$strings = $this->translation(seedId: $seedId, language: $tag)['strings'];
			if ($strings !== []) {
				$shipped[$language] = $strings;
			}
		}

		ksort(array: $shipped);
		return $shipped;
	}//end shippedTranslations()

	/**
	 * The one language a single-language run writes: the language applied,
	 * the source language when none was.
	 *
	 * @param array<string, mixed> $source  The seed as written.
	 * @param string               $applied The language applied, '' for none.
	 *
	 * @return DemoSeedLanguages The language.
	 */
	private static function singleLanguage(array $source, string $applied): DemoSeedLanguages {
		$single = WidgetTexts::baseLanguage(code: $applied);
		if ($single === '') {
			$single = self::sourceLanguage(seed: $source);
		}

		return new DemoSeedLanguages(source: $single);
	}//end singleLanguage()

	/**
	 * Publish the seed's public start page and kiosk playlists as its
	 * publisher, an administrator account of the seed.
	 *
	 * @param array<string, mixed> $definition `{publisher, startPage, enableStartPage, kioskPlaylists}`.
	 *
	 * @return array{startPage: string, kioskPlaylists: array<string, string>} The link and playlist tokens.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	private function publish(array $definition): array {
		$publisher = (string)($definition['publisher'] ?? '');
		$published = ['startPage' => '', 'kioskPlaylists' => []];
		if ($publisher === '') {
			return $published;
		}

		$startPage = (string)($definition['startPage'] ?? '');
		if ($startPage !== '') {
			$published['startPage'] = $this->publishing->publishStartPage(dashboardUuid: $startPage, publisher: $publisher);
			if (($definition['enableStartPage'] ?? false) === true) {
				$this->publishing->enableStartPage();
			}
		}

		foreach ((array)($definition['kioskPlaylists'] ?? []) as $playlist) {
			$name = (string)($playlist['name'] ?? '');
			$published['kioskPlaylists'][$name] = $this->publishing->ensurePlaylist(playlist: (array)$playlist, publisher: $publisher);
		}

		return $published;
	}//end publish()

	/**
	 * Ensure the seed's groups and users.
	 *
	 * @param array<string, mixed> $seed     The seed.
	 * @param string               $password The password for users this run creates.
	 * @param string               $language The translation applied, '' for none.
	 *
	 * @return array{createdGroups: array<int, string>, createdUsers: array<int, string>} What this run created.
	 */
	private function seedAccounts(array $seed, string $password, string $language=''): array {
		if ($this->parts->accounts->usesExisting(seed: $seed) === true) {
			return ['createdGroups' => [], 'createdUsers' => []];
		}

		return [
			'createdGroups' => $this->parts->accounts->ensureGroups(groups: (array)($seed['groups'] ?? [])),
			'createdUsers'  => $this->parts->accounts->ensureUsers(seed: $seed, password: $password, language: $language),
		];
	}//end seedAccounts()

	/**
	 * Uninstall every installed bundled showcase. Showcases are visible to
	 * everyone, so while one is installed no user ever sees the empty state
	 * of a first visit.
	 *
	 * @return array<int, string> The ids of the showcases uninstalled.
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function retireShowcases(): array {
		$retired = [];
		foreach (DemoShowcasesService::BUNDLED_IDS as $showcaseId) {
			if ($this->showcases->getInstalledUuid(showcaseId: $showcaseId) === '') {
				continue;
			}

			$this->showcases->uninstallShowcase(showcaseId: $showcaseId);
			$retired[] = $showcaseId;
		}

		return $retired;
	}//end retireShowcases()

	/**
	 * A seed dashboard whose create action label is a language map of every
	 * language this run writes (REQ-DCA-002); the rest stays as written.
	 *
	 * @param array<string, mixed> $definition The seed dashboard.
	 * @param DemoSeedLanguages    $languages  The languages written.
	 *
	 * @return array<string, mixed> The seed dashboard.
	 *
	 * @spec openspec/changes/dashboard-create-action/specs/dashboard-create-action/spec.md#requirement-req-dca-002-a-demo-seed-names-each-start-pages-create-action
	 */
	private function createActionInLanguages(array $definition, DemoSeedLanguages $languages): array {
		if (is_array($definition['createAction'] ?? null) === true && is_string($definition['createAction']['label'] ?? null) === true) {
			$definition['createAction']['label'] = $languages->text(value: $definition['createAction']['label']);
		}

		return $definition;
	}//end createActionInLanguages()

	/**
	 * Write every seeded dashboard with its texts in the languages this run
	 * writes and one translation per language.
	 *
	 * @param array<string, mixed>  $seed      The seed, in the source language when every language is written.
	 * @param DemoSeedLanguages     $languages The languages written.
	 * @param array<string, string> $display   The strings of the language single texts are written in.
	 *
	 * @return array<int, array<string, mixed>> Per dashboard: key, board, name, uuid, created, placed, skipped, fallbacks.
	 */
	private function seedDashboards(array $seed, DemoSeedLanguages $languages, array $display): array {
		$expander = new DemoSeedWidgets(
			tiles: (array)($seed['tiles'] ?? []),
			knownTypes: $this->showcases->renderableWidgetTypes(),
			enabledApps: array_fill_keys(keys: $this->appManager->getEnabledApps(), value: true),
			imagePath: fn (string $file): string => $this->content->imagePath(file: $file)
		);

		$result = [];
		foreach ((array)($seed['dashboards'] ?? []) as $definition) {
			$expanded = $expander->expand(entries: (array)($definition['widgets'] ?? []));
			$payloads = array_map(
				callback: fn (array $payload): array => $languages->placement(payload: $payload, display: $display),
				array: $expanded['placed']
			);
			$definition = $this->createActionInLanguages(definition: $definition, languages: $languages);
			$written  = $this->parts->dashboards->write(definition: $definition, payloads: $payloads);
			$this->parts->variants?->write(uuid: (string)$definition['uuid'], variants: $languages->variants(definition: $definition));
			$result[] = [
				'key'       => (string)$definition['key'],
				'board'     => (string)($definition['board'] ?? ''),
				'name'      => (string)$definition['name'],
				...$written,
				'placed'    => count($expanded['placed']),
				'skipped'   => $expanded['skipped'],
				'fallbacks' => $expanded['fallbacks'],
			];
		}

		return $result;
	}//end seedDashboards()

	/**
	 * Reset every first-run user to a first visit. The tour of every other
	 * demo user is marked seen by DemoSeedFirstRun::markTourSeenForSeed().
	 *
	 * @param array<int, array<string, mixed>> $users The seed users.
	 *
	 * @return array<string, int> Per first-run user, the dashboards removed.
	 */
	private function resetFirstRunUsers(array $users): array {
		$removed = [];
		foreach ($users as $user) {
			if (($user['firstRun'] ?? false) === true) {
				$userId           = (string)$user['id'];
				$removed[$userId] = $this->parts->firstRun->resetToFirstRun(userId: $userId);
			}
		}

		return $removed;
	}//end resetFirstRunUsers()
}//end class
