<?php

/**
 * ShippedTemplateService
 *
 * Lists and installs the admin templates LaunchPad ships with. A shipped
 * template is data: one file per template under `data/templates/<id>.json`,
 * holding a version number and one dashboard in the shape an export writes
 * (`dashboards/<uuid>.json` of a `launchpad-export-v1` archive).
 *
 * WHY IT GOES THROUGH THE IMPORTER. Installing wraps the definition in an
 * export archive and hands it to {@see ImportService}. A shipped template and
 * a file an administrator uploads therefore take one path, and a field the
 * importer drops is dropped for both, where a second builder would hide it.
 *
 * WHAT INSTALLING DOES NOT DO. It adds an admin template. It does not hand it
 * to anybody: which groups get it, and whether it is the default, is the
 * administrator's call, made here through the options or afterwards on the
 * Templates page.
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
 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-018
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Kernel\Contracts\ShippedTemplateServiceInterface;
use OCA\LaunchPad\Support\WidgetTexts;
use OCP\AppFramework\Db\DoesNotExistException;
use RuntimeException;
use ZipArchive;

/**
 * List and install the templates shipped in `data/templates`.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *      Wires the importer, the template service, the mapper and four
 *      Nextcloud services for one job; each is used once.
 *
 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-018
 */
class ShippedTemplateService implements ShippedTemplateServiceInterface {
	/**
	 * App config key prefix: `shipped_template_<id>` holds the UUID of the
	 * template the last install created. Empty means not installed.
	 *
	 * @var string
	 */
	public const CONFIG_PREFIX = 'shipped_template_';

	/**
	 * App config key prefix for the version that install carried.
	 *
	 * @var string
	 */
	public const CONFIG_VERSION_PREFIX = 'shipped_template_version_';

	/**
	 * Optional data-directory override (test seam).
	 *
	 * @var string|null
	 */
	private ?string $dataDirOverride = null;

	/**
	 * Constructor.
	 *
	 * @param ImportService           $importService Reads the archive the definition is wrapped in.
	 * @param AdminTemplateService    $templateService Sets the groups and the default flag.
	 * @param ShippedTemplateStore    $store The dashboard mapper and app config.
	 * @param ShippedTemplatePlatform $platform The widget manager and group manager.
	 */
	public function __construct(
		private readonly ImportService $importService,
		private readonly AdminTemplateService $templateService,
		private readonly ShippedTemplateStore $store,
		private readonly ShippedTemplatePlatform $platform,
	) {
	}//end __construct()

	/**
	 * Point the service at another definitions directory (tests only).
	 *
	 * @param string $path Absolute path to a directory of `<id>.json` files.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-018
	 */
	public function setDataDirForTesting(string $path): void {
		$this->dataDirOverride = $path;
	}//end setDataDirForTesting()

	/**
	 * Every shipped template, with whether it is installed here.
	 *
	 * @return array<int, array<string, mixed>> One descriptor per template.
	 *
	 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-018
	 */
	#[\Override]
	public function listTemplates(): array {
		$result = [];
		foreach (self::SHIPPED_IDS as $id) {
			$definition = $this->readDefinition(templateId: $id);
			$dashboard = $definition['dashboard'];
			$installedUuid = $this->findInstalledUuid(templateId: $id);

			$installedVersion = null;
			if ($installedUuid !== '') {
				$installedVersion = $this->store->appConfig->getValueInt(
					Application::APP_ID,
					self::CONFIG_VERSION_PREFIX . $id,
					0
				);
			}

			$result[] = [
				'id' => $id,
				'name' => (string)$dashboard['name'],
				'description' => (string)($dashboard['description'] ?? ''),
				'language' => (string)($definition['language'] ?? 'en'),
				'version' => (int)$definition['templateVersion'],
				'widgetCount' => count($dashboard['widgets']),
				'isInstalled' => $installedUuid !== '',
				'installedUuid' => $installedUuid,
				'installedVersion' => $installedVersion,
				// REQ-TMPL-020: a newer version ships than the one installed.
				'updateAvailable' => $installedUuid !== '' && $installedVersion < (int)$definition['templateVersion'],
				'missingWidgets' => $this->findMissingWidgets(widgets: $dashboard['widgets']),
				'registers' => $this->findRegisters(widgets: $dashboard['widgets']),
			];
		}//end foreach

		return $result;
	}//end listTemplates()

	/**
	 * Install a shipped template as an admin template.
	 *
	 * Already installed and not forced: nothing is added, but the groups and
	 * the default flag are still applied, so a deploy script can run twice.
	 * Forced: a fresh copy is added and becomes the recorded install. The
	 * earlier one stays, because users' dashboards made from it point at it.
	 *
	 * @param string               $templateId The shipped template id.
	 * @param array<string, mixed> $options    Optional `targetGroups` (groups whose members get the
	 *                                         template; empty leaves the definition's groups),
	 *                                         `makeDefault` (make it the default template for
	 *                                         everyone; false), `force` (add a fresh copy even when
	 *                                         installed; false) and `userId` (who runs the install,
	 *                                         for the archive; 'cli').
	 *
	 * @return array{templateId:string, uuid:string, id:int, version:int, alreadyInstalled:bool,
	 *               targetGroups:array<int,string>, isDefault:bool, missingWidgets:array<int,string>,
	 *               registers:array<int,string>}
	 *
	 * @throws InvalidArgumentException When the id or a group is unknown.
	 * @throws RuntimeException When the definition or the import fails.
	 *
	 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-018
	 */
	#[\Override]
	public function install(string $templateId, array $options=[]): array {
		$options     += ['targetGroups' => [], 'makeDefault' => false, 'force' => false, 'userId' => 'cli'];
		$targetGroups = $options['targetGroups'];
		$makeDefault  = $options['makeDefault'];
		$force        = $options['force'];
		$userId       = $options['userId'];
		$definition = $this->readDefinition(templateId: $templateId);

		// A mistyped group would target nobody and still report success.
		foreach ($targetGroups as $group) {
			if ($this->platform->groupManager->groupExists(gid: $group) === false) {
				throw new InvalidArgumentException(message: 'Unknown group: ' . $group);
			}
		}

		$alreadyInstalled = false;
		$uuid = $this->findInstalledUuid(templateId: $templateId);
		if ($uuid !== '' && $force === false) {
			$alreadyInstalled = true;
			$dashboardId = (int)$this->store->dashboardMapper->findByUuid(uuid: $uuid)->getId();
		}

		if ($alreadyInstalled === false) {
			$created = $this->importDefinition(definition: $definition, userId: $userId);
			$uuid = $created['uuid'];
			$dashboardId = $created['id'];
			$this->store->appConfig->setValueString(Application::APP_ID, self::CONFIG_PREFIX . $templateId, $uuid);
			$this->store->appConfig->setValueInt(
				Application::APP_ID,
				self::CONFIG_VERSION_PREFIX . $templateId,
				(int)$definition['templateVersion']
			);
		}

		$update = [];
		if ($targetGroups !== []) {
			$update['targetGroups'] = array_values(array: $targetGroups);
		}

		if ($makeDefault === true) {
			$update['isDefault'] = true;
		}

		$template = $this->store->dashboardMapper->find(id: $dashboardId);
		if ($update !== []) {
			$template = $this->templateService->updateTemplate(id: $dashboardId, data: $update);
		}

		return [
			'templateId' => $templateId,
			'uuid' => $uuid,
			'id' => $dashboardId,
			'version' => (int)$definition['templateVersion'],
			'alreadyInstalled' => $alreadyInstalled,
			'targetGroups' => $template->getTargetGroupsArray(),
			'isDefault' => $template->getIsDefault() === 1,
			'missingWidgets' => $this->findMissingWidgets(widgets: $definition['dashboard']['widgets']),
			'registers' => $this->findRegisters(widgets: $definition['dashboard']['widgets']),
		];
	}//end install()

	/**
	 * The installed template of a shipped id, or null when it is not
	 * installed (or the installed one was deleted).
	 *
	 * @param string $templateId The shipped template id.
	 *
	 * @return Dashboard|null The installed admin template.
	 *
	 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-020
	 */
	public function findInstalled(string $templateId): ?Dashboard {
		$uuid = $this->findInstalledUuid(templateId: $templateId);
		if ($uuid === '') {
			return null;
		}

		return $this->store->dashboardMapper->findByUuid(uuid: $uuid);
	}//end findInstalled()

	/**
	 * Read and check one shipped definition.
	 *
	 * @param string $templateId The shipped template id.
	 *
	 * @return array{templateVersion:int, dashboard:array<string, mixed>, language?:string}
	 *
	 * @throws InvalidArgumentException When the id is not a shipped template.
	 * @throws RuntimeException When the file is missing or malformed.
	 *
	 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-018
	 */
	public function readDefinition(string $templateId): array {
		if (in_array(needle: $templateId, haystack: self::SHIPPED_IDS, strict: true) === false) {
			throw new InvalidArgumentException(
				message: 'Unknown template: ' . $templateId
					. '. Shipped templates: ' . implode(separator: ', ', array: self::SHIPPED_IDS)
			);
		}

		$path = $this->templateDir() . '/' . $templateId . '.json';

		$decoded = null;
		if (is_readable(filename: $path) === true) {
			$decoded = json_decode(json: (string)file_get_contents(filename: $path), associative: true);
		}

		// A packaging error must be loud: an empty definition would install
		// an empty template and report success.
		if (is_array($decoded) === false
			|| is_int($decoded['templateVersion'] ?? null) === false
			|| $this->isUsableDashboard(dashboard: ($decoded['dashboard'] ?? null)) === false
		) {
			throw new RuntimeException(message: 'Template definition missing or malformed: ' . $path);
		}

		return $decoded;
	}//end readDefinition()

	/**
	 * Whether a definition's dashboard can be installed: it has a UUID, a
	 * name and at least one widget.
	 *
	 * @param mixed $dashboard The decoded `dashboard` value.
	 *
	 * @return bool True when it can be installed.
	 */
	private function isUsableDashboard(mixed $dashboard): bool {
		return is_array($dashboard) === true
			&& is_string($dashboard['uuid'] ?? null) === true
			&& is_string($dashboard['name'] ?? null) === true
			&& is_array($dashboard['widgets'] ?? null) === true
			&& $dashboard['widgets'] !== [];
	}//end isUsableDashboard()

	/**
	 * The UUID of the installed copy, or '' when there is none.
	 *
	 * A recorded UUID whose template was deleted counts as not installed, so
	 * the template can be added again without `--force`.
	 *
	 * @param string $templateId The shipped template id.
	 *
	 * @return string The UUID, or an empty string.
	 */
	private function findInstalledUuid(string $templateId): string {
		$uuid = $this->store->appConfig->getValueString(Application::APP_ID, self::CONFIG_PREFIX . $templateId, '');
		if ($uuid === '') {
			return '';
		}

		try {
			$this->store->dashboardMapper->findByUuid(uuid: $uuid);
		} catch (DoesNotExistException) {
			return '';
		}

		return $uuid;
	}//end findInstalledUuid()

	/**
	 * The Nextcloud dashboard widgets the template shows that no app on this
	 * instance registers. Such a widget is still placed, so the template has
	 * one shape everywhere; the list tells the administrator which app is
	 * missing.
	 *
	 * @param array<int, mixed> $widgets The definition's widgets.
	 *
	 * @return array<int, string> Widget ids nothing here registers.
	 */
	private function findMissingWidgets(array $widgets): array {
		$registered = [];
		foreach ($this->platform->dashboardMgr->getWidgets() as $widget) {
			$registered[$widget->getId()] = true;
		}

		$missing = [];
		foreach ($widgets as $widget) {
			if (is_array($widget) === false || ($widget['widgetId'] ?? '') !== 'nc-widget') {
				continue;
			}

			$proxied = (string)($widget['content']['widgetId'] ?? '');
			if ($proxied !== '' && isset($registered[$proxied]) === false) {
				$missing[] = $proxied;
			}
		}

		return $missing;
	}//end findMissingWidgets()

	/**
	 * The registers the template's lists read, in the order they first
	 * appear. LaunchPad does not know which of them are on this instance:
	 * a list that asked to be hidden when its register is not here hides
	 * itself on the page (REQ-TMPL-022). The administrator reads the
	 * names and knows which apps the template expects.
	 *
	 * @param array<int, mixed> $widgets The definition's widgets.
	 *
	 * @return array<int, string> Register slugs, each once.
	 *
	 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
	 */
	private function findRegisters(array $widgets): array {
		$registers = [];
		foreach ($widgets as $widget) {
			if (is_array($widget) === false) {
				continue;
			}

			// A list names its register at the top of its content, a number
			// (the app tiles of Mijn werkdag 4), a meter and an object table
			// under `source`.
			$content = (array)($widget['content'] ?? []);
			if (($widget['widgetId'] ?? '') === 'object-list') {
				$registers[] = (string)($content['register'] ?? '');
			}

			if (in_array(needle: ($widget['widgetId'] ?? ''), haystack: ['stat', 'object-table', 'gauge'], strict: true) === true) {
				$registers[] = (string)(((array)($content['source'] ?? []))['register'] ?? '');
			}

			// The commercial board's meter sums segments, each with its own
			// source; its chart reads a `dataSource` and further bucket sources.
			foreach ((array)($content['segments'] ?? []) as $segment) {
				$registers[] = (string)(((array)(((array)$segment)['source'] ?? []))['register'] ?? '');
			}

			if (($widget['widgetId'] ?? '') === 'chart') {
				$dataSource  = (array)($content['dataSource'] ?? []);
				$registers[] = (string)($dataSource['register'] ?? '');
				foreach ((array)(((array)($dataSource['bucket'] ?? []))['sources'] ?? []) as $extra) {
					$registers[] = (string)(((array)$extra)['register'] ?? '');
				}
			}
		}//end foreach

		return array_values(array: array_unique(array: array_filter($registers)));
	}//end findRegisters()

	/**
	 * Wrap the definition in an export archive and import it.
	 *
	 * @param array<string, mixed> $definition The shipped definition.
	 * @param string               $userId     Who runs the install.
	 *
	 * @return array{sourceUuid:string, uuid:string, id:int} The template created.
	 *
	 * @throws RuntimeException When the archive cannot be built or the import skips it.
	 */
	private function importDefinition(array $definition, string $userId): array {
		$zipPath = $this->buildArchive(dashboard: $this->withLanguages(definition: $definition)['dashboard']);

		try {
			$result = $this->importService->import(
				zipPath: $zipPath,
				preserveUuids: false,
				currentUserId: $userId
			);
		} finally {
			if (file_exists(filename: $zipPath) === true) {
				unlink(filename: $zipPath);
			}
		}

		if ($result['dashboards'] === []) {
			$reason = (string)($result['errors'][0]['message'] ?? 'the import created nothing');
			throw new RuntimeException(message: 'Template not installed: ' . $reason);
		}

		return $result['dashboards'][0];
	}//end importDefinition()

	/**
	 * The directory the shipped definitions are read from.
	 *
	 * @return string The directory, without a trailing slash.
	 */
	private function templateDir(): string {
		return ($this->dataDirOverride ?? dirname(path: __DIR__, levels: 2) . '/data/templates');
	}//end templateDir()

	/**
	 * The definition with every translatable text of its widgets as a
	 * language map of the languages shipped beside it, the way the demo seed
	 * writes them: a reader then sees the texts in their own Nextcloud
	 * language and the template's language where no translation exists.
	 * Without this a template written in Dutch showed Dutch template texts
	 * next to the widgets' own texts in the reader's language.
	 *
	 * @param array<string, mixed> $definition The shipped definition.
	 *
	 * @return array<string, mixed> The definition to import.
	 *
	 * @spec openspec/changes/template-texts-per-language/specs/admin-templates/spec.md#requirement-req-tmpl-030-a-shipped-template-installs-its-texts-in-every-language-it-ships
	 */
	public function withLanguages(array $definition): array {
		$translations = $this->readTranslations(templateId: (string)($definition['templateId'] ?? ''));
		if ($translations === [] || is_array($definition['dashboard']['widgets'] ?? null) === false) {
			return $definition;
		}

		$languages = new DemoSeedLanguages(
			source: WidgetTexts::baseLanguage(code: ($definition['language'] ?? 'en')),
			translations: $translations
		);
		foreach ($definition['dashboard']['widgets'] as $index => $widget) {
			if (is_array($widget) === true) {
				$definition['dashboard']['widgets'][$index] = $languages->placement(payload: $widget, display: []);
			}
		}

		return $definition;
	}//end withLanguages()

	/**
	 * The translations shipped beside a template: `<id>.<language>.json`,
	 * each a `language` and a `strings` map of every source text to its
	 * translation.
	 *
	 * @param string $templateId The shipped template id.
	 *
	 * @return array<string, array<string, string>> Per language, each source text and its translation.
	 */
	private function readTranslations(string $templateId): array {
		$translations = [];
		if ($templateId === '') {
			return $translations;
		}

		$files = glob(pattern: $this->templateDir() . '/' . $templateId . '.*.json');
		if ($files === false) {
			$files = [];
		}

		foreach ($files as $path) {
			$decoded  = json_decode(json: (string)file_get_contents(filename: $path), associative: true);
			$language = WidgetTexts::baseLanguage(code: ($decoded['language'] ?? ''));
			if ($language === '' || is_array($decoded['strings'] ?? null) === false) {
				continue;
			}

			$translations[$language] = array_filter(
				array: $decoded['strings'],
				callback: static fn (mixed $text, mixed $source): bool => is_string($text) === true && $text !== '' && is_string($source) === true,
				mode: ARRAY_FILTER_USE_BOTH
			);
		}

		return $translations;
	}//end readTranslations()

	/**
	 * Write a one-dashboard `launchpad-export-v1` archive to a temp file.
	 *
	 * @param array<string, mixed> $dashboard The dashboard payload.
	 *
	 * @return string Path of the archive.
	 *
	 * @throws RuntimeException When the archive cannot be written.
	 */
	private function buildArchive(array $dashboard): string {
		$zipPath = tempnam(directory: sys_get_temp_dir(), prefix: 'launchpad-template-');
		$zip = new ZipArchive();
		if ($zipPath === false || $zip->open(filename: $zipPath, flags: ZipArchive::OVERWRITE) !== true) {
			throw new RuntimeException(message: 'Could not write the template archive.');
		}

		$flags = (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$zip->addFromString(
			name: 'manifest.json',
			content: (string)json_encode(
				value: ['schemaVersion' => 1, 'scope' => 'dashboard', 'dashboardCount' => 1],
				flags: $flags
			)
		);
		$zip->addFromString(
			name: 'dashboards/' . $dashboard['uuid'] . '.json',
			content: (string)json_encode(value: $dashboard, flags: $flags)
		);
		$zip->close();

		return $zipPath;
	}//end buildArchive()
}//end class
