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
use OCP\AppFramework\Db\DoesNotExistException;
use RuntimeException;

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
	 * @param ShippedTemplateArchive  $archive The writer of the import archive.
	 * @param ShippedTemplateTexts    $texts The reader of the shipped translations.
	 * @param ShippedTemplateRegisters $registers Names the registers the widgets read.
	 */
	public function __construct(
		private readonly ImportService $importService,
		private readonly AdminTemplateService $templateService,
		private readonly ShippedTemplateStore $store,
		private readonly ShippedTemplatePlatform $platform,
		private readonly ShippedTemplateArchive $archive=new ShippedTemplateArchive(),
		private readonly ShippedTemplateTexts $texts=new ShippedTemplateTexts(),
		private readonly ShippedTemplateRegisters $registers=new ShippedTemplateRegisters(),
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
			$result[] = $this->describeTemplate(id: $id);
		}

		return $result;
	}//end listTemplates()

	/**
	 * The descriptor of one shipped template, with its install state.
	 *
	 * @param string $id The shipped template id.
	 *
	 * @return array<string, mixed> The descriptor.
	 */
	private function describeTemplate(string $id): array {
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

		return [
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
			'registers' => $this->registers->find(widgets: $dashboard['widgets']),
		];
	}//end describeTemplate()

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

		$this->assertGroupsExist(groups: $targetGroups);
		$installed        = $this->installOrFind(templateId: $templateId, definition: $definition, force: $force, userId: $userId);
		$uuid             = $installed['uuid'];
		$dashboardId      = $installed['id'];
		$alreadyInstalled = $installed['alreadyInstalled'];

		$update   = $this->installUpdate(targetGroups: $targetGroups, makeDefault: $makeDefault);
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
			'registers' => $this->registers->find(widgets: $definition['dashboard']['widgets']),
		];
	}//end install()

	/**
	 * Refuse a group that does not exist: a mistyped one would target nobody and still report success.
	 *
	 * @param array<int, string> $groups The group ids.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a group is unknown.
	 */
	private function assertGroupsExist(array $groups): void {
		foreach ($groups as $group) {
			if ($this->platform->groupManager->groupExists(gid: $group) === false) {
				throw new InvalidArgumentException(message: 'Unknown group: ' . $group);
			}
		}
	}//end assertGroupsExist()

	/**
	 * The recorded install of a shipped id, or a fresh one when none exists or a copy is forced.
	 *
	 * @param string               $templateId The shipped template id.
	 * @param array<string, mixed> $definition The checked definition.
	 * @param mixed                $force      Add a fresh copy even when installed (anything but `false`).
	 * @param string               $userId     Who runs the install, for the archive.
	 *
	 * @return array{uuid:string, id:int, alreadyInstalled:bool} The template.
	 */
	private function installOrFind(string $templateId, array $definition, mixed $force, string $userId): array {
		$uuid = $this->findInstalledUuid(templateId: $templateId);
		if ($uuid !== '' && $force === false) {
			$id = (int)$this->store->dashboardMapper->findByUuid(uuid: $uuid)->getId();

			return ['uuid' => $uuid, 'id' => $id, 'alreadyInstalled' => true];
		}

		$created = $this->installFresh(templateId: $templateId, definition: $definition, userId: $userId);

		return ['uuid' => $created['uuid'], 'id' => $created['id'], 'alreadyInstalled' => false];
	}//end installOrFind()

	/**
	 * Import a definition as a new admin template and record it as the install of its id.
	 *
	 * @param string               $templateId The shipped template id.
	 * @param array<string, mixed> $definition The checked definition.
	 * @param string               $userId     Who runs the install, for the archive.
	 *
	 * @return array{uuid:string, id:int} The created template.
	 */
	private function installFresh(string $templateId, array $definition, string $userId): array {
		$created = $this->importDefinition(definition: $definition, userId: $userId);
		$this->store->appConfig->setValueString(Application::APP_ID, self::CONFIG_PREFIX . $templateId, $created['uuid']);
		$this->store->appConfig->setValueInt(
			Application::APP_ID,
			self::CONFIG_VERSION_PREFIX . $templateId,
			(int)$definition['templateVersion']
		);

		return $created;
	}//end installFresh()

	/**
	 * The template fields an install applies on top of the definition.
	 *
	 * @param array<int, string> $targetGroups Groups whose members get the template.
	 * @param mixed              $makeDefault  Whether it becomes the default template (only `true` counts).
	 *
	 * @return array<string, mixed> The fields to update, empty when none.
	 */
	private function installUpdate(array $targetGroups, mixed $makeDefault): array {
		$update = [];
		if ($targetGroups !== []) {
			$update['targetGroups'] = array_values(array: $targetGroups);
		}

		if ($makeDefault === true) {
			$update['isDefault'] = true;
		}

		return $update;
	}//end installUpdate()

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
		$registered = $this->platform->registeredWidgetIds();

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
		$zipPath = $this->archive->write(dashboard: $this->withLanguages(definition: $definition)['dashboard']);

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
	 * language map of the languages shipped beside it.
	 *
	 * @param array<string, mixed> $definition The shipped definition.
	 *
	 * @return array<string, mixed> The definition to import.
	 *
	 * @spec openspec/changes/template-texts-per-language/specs/admin-templates/spec.md#requirement-req-tmpl-030-a-shipped-template-installs-its-texts-in-every-language-it-ships
	 */
	public function withLanguages(array $definition): array {
		return $this->texts->withLanguages(definition: $definition, dir: $this->templateDir());
	}//end withLanguages()
}//end class
