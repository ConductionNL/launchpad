<?php

/**
 * AdminTemplateMigration
 *
 * Turns every admin template that is served as a live dashboard into a
 * normal group-shared dashboard: the default of its groups, or of the
 * organisation when it targets none.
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

use DateTime;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use ReflectionClass;

/**
 * Migrates live admin templates to group-shared dashboards.
 *
 * Rules (design.md of the change):
 * - targets g1..gn: the row itself becomes group-shared for g1, a copy with
 *   the same widgets is made for each further group;
 * - targeted and default: also the default of each of those groups;
 * - untargeted and default: the organisation default (`default` group);
 * - untargeted, not default: left alone, a gallery template only.
 *
 * Idempotent: a converted row is no longer an admin template.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) UuidV4 is a pure generator of random v4 UUIDs.
 *
 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/specs/admin-templates/spec.md#requirement-req-tmpl-024-live-admin-templates-migrate-to-normal-shared-dashboards
 */
class AdminTemplateMigration {
	/**
	 * Fields a copy for another group never takes over from the source.
	 *
	 * @var string[]
	 */
	private const NOT_COPIED = ['id', 'uuid', 'groupId', 'slug', 'publishedVersionId', 'scheduledVersionId'];

	/**
	 * Constructor
	 *
	 * @param DashboardMapper       $dashboards The dashboard mapper.
	 * @param WidgetPlacementMapper $placements The placement mapper.
	 */
	public function __construct(
		private readonly DashboardMapper $dashboards,
		private readonly WidgetPlacementMapper $placements,
	) {
	}//end __construct()

	/**
	 * What the migration would do, without writing anything (`--dry-run`).
	 *
	 * @return list<array{uuid: string, name: string, action: string, groups: list<string>, default: bool}>
	 *         One line per admin template; `action` is `group`, `organisation` or `gallery`.
	 *
	 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-2
	 */
	public function dryRun(): array {
		$report = [];
		foreach ($this->dashboards->findAdminTemplates() as $template) {
			$report[] = $this->plan(template: $template);
		}

		return $report;
	}//end dryRun()

	/**
	 * Carry out the migration.
	 *
	 * @return list<array{uuid: string, name: string, action: string, groups: list<string>, default: bool}>
	 *         One line per admin template, as {@see self::dryRun()} reports it.
	 *
	 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-2
	 */
	public function run(): array {
		$report = [];
		foreach ($this->dashboards->findAdminTemplates() as $template) {
			$line = $this->plan(template: $template);
			if ($line['action'] !== 'gallery') {
				$this->apply(template: $template, groups: $line['groups'], isDefault: $line['default']);
			}

			$report[] = $line;
		}

		return $report;
	}//end run()

	/**
	 * What one template becomes.
	 *
	 * @param Dashboard $template The admin template.
	 *
	 * @return array{uuid: string, name: string, action: string, groups: list<string>, default: bool}
	 */
	private function plan(Dashboard $template): array {
		$groups    = $this->targetGroups(template: $template);
		$isDefault = (int)$template->getIsDefault() === 1;
		$action    = 'group';
		if ($groups === [] && $isDefault === true) {
			$action = 'organisation';
			$groups = [Dashboard::DEFAULT_GROUP_ID];
		}

		if ($groups === []) {
			$action = 'gallery';
		}

		return [
			'uuid'    => (string)$template->getUuid(),
			'name'    => (string)$template->getName(),
			'action'  => $action,
			'groups'  => $groups,
			'default' => $isDefault,
		];
	}//end plan()

	/**
	 * The real groups a template targets, without the reserved `default`
	 * group (which means "everyone", that is: untargeted).
	 *
	 * @param Dashboard $template The admin template.
	 *
	 * @return list<string>
	 */
	private function targetGroups(Dashboard $template): array {
		$groups = [];
		foreach ($template->getTargetGroupsArray() as $group) {
			if (is_string($group) === true && $group !== '' && $group !== Dashboard::DEFAULT_GROUP_ID) {
				$groups[] = $group;
			}
		}

		return array_values(array_unique($groups));
	}//end targetGroups()

	/**
	 * Convert the template in place for the first group and copy it for the rest.
	 *
	 * @param Dashboard    $template  The admin template.
	 * @param list<string> $groups    The groups it becomes the dashboard of.
	 * @param bool         $isDefault Whether it becomes their default.
	 *
	 * @return void
	 */
	private function apply(Dashboard $template, array $groups, bool $isDefault): void {
		$first = array_shift($groups);
		foreach ($groups as $group) {
			$this->copyFor(source: $template, groupId: $group, isDefault: $isDefault);
		}

		$template->setType(Dashboard::TYPE_GROUP_SHARED);
		$template->setGroupId($first);
		$template->setTargetGroups(null);
		$template->setUpdatedAt($this->now());
		$this->dashboards->update(entity: $template);
		if ($isDefault === true) {
			$this->makeDefault(groupId: (string)$first, uuid: (string)$template->getUuid());
		}
	}//end apply()

	/**
	 * A group-shared copy of the template, with its widgets, for one more group.
	 *
	 * @param Dashboard $source    The admin template.
	 * @param string    $groupId   The group.
	 * @param bool      $isDefault Whether the copy becomes the group's default.
	 *
	 * @return void
	 */
	private function copyFor(Dashboard $source, string $groupId, bool $isDefault): void {
		$copy = new Dashboard();
		foreach ($this->fields() as $field) {
			if (in_array($field, self::NOT_COPIED, true) === true) {
				continue;
			}

			// Entity setters resolve via __call with $args[0].
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$copy->{'set'.ucfirst($field)}($source->{'get'.ucfirst($field)}());
		}

		$copy->setUuid(UuidV4::generate());
		$copy->setType(Dashboard::TYPE_GROUP_SHARED);
		$copy->setGroupId($groupId);
		$copy->setTargetGroups(null);
		$slug = (string)$source->getSlug();
		if ($slug !== '') {
			$copy->setSlug($slug.'-'.$groupId);
		}
		$copy->setCreatedAt($this->now());
		$copy->setUpdatedAt($this->now());
		$copy = $this->dashboards->insert(entity: $copy);
		$this->placements->cloneToDashboard(
			sourceDashboardId: (int)$source->getId(),
			targetDashboardId: (int)$copy->getId()
		);
		if ($isDefault === true) {
			$this->makeDefault(groupId: $groupId, uuid: (string)$copy->getUuid());
		}
	}//end copyFor()

	/**
	 * The persisted fields of a dashboard: its declared properties, without
	 * the entity's own bookkeeping (`_`-prefixed).
	 *
	 * @return list<string>
	 */
	private function fields(): array {
		$fields = [];
		foreach ((new ReflectionClass(Dashboard::class))->getProperties() as $property) {
			$name = $property->getName();
			if ($property->isStatic() === false && str_starts_with($name, '_') === false) {
				$fields[] = $name;
			}
		}

		return $fields;
	}//end fields()

	/**
	 * Make one dashboard the only default of its group: the template was
	 * what the members saw, because the template rung ran first.
	 *
	 * @param string $groupId The group.
	 * @param string $uuid    The dashboard.
	 *
	 * @return void
	 */
	private function makeDefault(string $groupId, string $uuid): void {
		$this->dashboards->clearGroupDefaults(groupId: $groupId, exceptUuid: $uuid);
		$this->dashboards->setGroupDefaultUuid(groupId: $groupId, uuid: $uuid);
	}//end makeDefault()

	/**
	 * The current time in the stored format.
	 *
	 * @return string
	 */
	private function now(): string {
		return (new DateTime())->format(format: 'Y-m-d H:i:s');
	}//end now()
}//end class
