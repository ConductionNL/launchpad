<?php

/**
 * Apply Action Baseline Repair Step
 *
 * Broadens the ADR-023 action-authorization matrix on an ALREADY-INSTALLED
 * instance so the ordinary end-user surface is reachable by non-admins.
 *
 * `InitializeActions` only seeds when the matrix is empty, so every instance
 * installed before the baseline shipped is stuck on the old
 * "every action => [\"admin\"]" seed: the first AJAX call a non-admin session
 * makes fails with `Action 'dashboard.list' requires admin rights`, and the
 * app is admin-only until somebody hand-edits the matrix. This step fixes
 * those instances without trampling deliberate admin customisation: an entry
 * is only rewritten when it still holds the pristine `["admin"]` default (or
 * is absent entirely). Anything an admin has touched is left alone.
 *
 * Runs at most once per baseline version — the version marker is WRITTEN
 * after a successful pass, so the step is idempotent and an admin who
 * deliberately narrows an action back down to admin-only does not get it
 * re-broadened on the next upgrade.
 *
 * @category Repair
 * @package  OCA\LaunchPad\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/architecture/adr-023-action-authorization.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Repair;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Service\ActionAuthService;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Broaden pristine admin-only matrix entries to the shipped non-admin baseline.
 *
 * @spec openspec/architecture/adr-023-action-authorization.md
 */
class ApplyActionBaseline implements IRepairStep {
	/**
	 * Path to the shipped seed, which is the single source of truth for
	 * which actions belong to the non-admin baseline.
	 */
	private const SEED_PATH = __DIR__ . '/../actions.seed.json';

	/**
	 * App-config key recording the baseline version already applied.
	 *
	 * MUST be written whenever the step completes — a version gate whose
	 * key is never written is not a gate, it just re-runs forever.
	 */
	private const VERSION_KEY = 'actions_baseline_version';

	/**
	 * The baseline revision this build ships. Bump when the shipped
	 * baseline changes AND the change should reach existing instances.
	 */
	private const BASELINE_VERSION = 10;

	/**
	 * Actions each revision ADDED to the baseline, keyed by revision.
	 *
	 * An instance that already applied an earlier revision only receives
	 * what later revisions added. Re-applying the whole baseline would
	 * re-broaden every action an admin has since set back to admin-only,
	 * because such an entry looks exactly like the pristine default; that
	 * would overrule a deliberate decision, so later revisions list their
	 * additions instead.
	 *
	 * v2: `admin.get-my-role`. `GET /api/me/role` exists so a user can learn
	 * their own LaunchPad role (REQ-ROLE-006: "any authenticated user"), and
	 * it was seeded admin-only, so every user it exists for got HTTP 403. It
	 * returns only the caller's own role, so opening it widens nothing.
	 *
	 * v3: the dashboard owner's own versions, metadata values and widget
	 * visibility rules (REQ-VERS-002..005, REQ-MDFL-005, REQ-VIS-002). They were
	 * seeded admin-only, so an owner got HTTP 403 on their own dashboard.
	 * Each route still checks ownership per object, so opening the action
	 * reaches no one else's dashboard.
	 *
	 * v4: the owner's own language versions (REQ-LANGUI-001, REQ-DASH-040..043).
	 * They were seeded admin-only, so an owner got HTTP 403 adding, editing,
	 * deleting or promoting a variant of their own dashboard. Every translation
	 * write still checks ownership per dashboard.
	 *
	 * v5: the owner adds visibility rules to the widgets of their own
	 * dashboard (REQ-VIS-001, Ruben 21 Nov 2026). The route checks placement
	 * ownership before it writes, so the action reaches no one else's widget.
	 *
	 * v6: the owner publishes, unpublishes and schedules their own dashboard
	 * (REQ-DASH-032..034, REQ-SCHEDUI-001, Ruben 21 Nov 2026). Each route
	 * still checks owner-or-admin per dashboard, so admins keep the right
	 * for every dashboard and an owner reaches only their own.
	 *
	 * v7: the owner changes and removes the visibility rules of their own
	 * dashboard's widgets (REQ-VIS-003, REQ-VIS-004, Ruben 21 Nov 2026).
	 * Each route checks placement ownership first; a Nextcloud administrator
	 * keeps the right for every dashboard.
	 *
	 * v8: reading the organisation menu and where it sits (REQ-ONAV-002). The
	 * read routes filter the tree by the caller's groups, but the actions were
	 * seeded admin-only, so every user's start page asked twice and got HTTP
	 * 403. Writing the menu stays admin-only.
	 *
	 * v9: listing people for the People, New colleagues and Birthdays widgets
	 * (REQ-PPL-015, Ruben 27 Nov 2026). It was seeded admin-only, so those
	 * widgets were empty for everyone else. The listing follows Nextcloud's
	 * user-enumeration settings, so it shows no one a user could not already
	 * find in the share dialog.
	 *
	 * @var array<int, array<int, string>>
	 */
	private const REVISION_ADDITIONS = [
		2 => ['admin.get-my-role'],
		3 => [
			'dashboard-metadata.set-metadata',
			'dashboard-version.list-versions',
			'dashboard-version.fetch-version',
			'dashboard-version.create-version',
			'dashboard-version.restore-version',
			'rule.get-rules',
		],
		4 => [
			'dashboard-translation.create',
			'dashboard-translation.update',
			'dashboard-translation.destroy',
			'dashboard-translation.set-primary',
		],
		5 => ['rule.add-rule'],
		6 => [
			'dashboard.publish',
			'dashboard.unpublish',
			'dashboard.schedule',
		],
		7 => [
			'rule.update-rule',
			'rule.delete-rule',
		],
		8 => [
			'admin-org-navigation.get-org-navigation',
		],
		9 => ['people-widget.get-users'],
	];

	/**
	 * Actions each revision adds ONLY where the stored matrix lacks them.
	 *
	 * Unlike {@see self::REVISION_ADDITIONS}, an entry that exists in any form
	 * (including the pristine `["admin"]`) is left exactly as it is; a missing
	 * entry is added with the groups the seed gives it on a fresh install.
	 *
	 * v10: the seed entries added after baseline v1 that no revision carried,
	 * so an upgraded instance lacked them while a fresh install had them.
	 * Missing `dashboard-presence.join`, for one, gave every non-admin HTTP 403
	 * on entering edit mode (Ruben 9 Dec 2026).
	 *
	 * @var array<int, array<int, string>>
	 */
	private const REVISION_FILLS = [
		10 => [
			'announcement.read',
			'announcement.manage',
			'announcement.follow',
			'announcement.comment',
			'analytics.get-retention',
			'analytics.set-retention',
			'catalogue.list',
			'catalogue.request',
			'catalogue.manage',
			'catalogue.decide',
			'office-tiles.list',
			'office-tiles.create',
			'dashboard-presence.join',
			'dashboard-presence.leave',
			'search-shortcut.list',
			'search-shortcut.save',
			'profile-fields.get-own',
			'profile-fields.save-own',
			'profile-fields.get-definitions',
			'profile-fields.save-definitions',
			'tile.discover',
			'widget.import-bookmarks',
			'scheduled-exports.list',
			'scheduled-exports.create',
			'scheduled-exports.read',
			'scheduled-exports.update',
			'scheduled-exports.delete',
			'scheduled-exports.run',
			'scheduled-exports.preview',
			'scheduled-exports.runs',
			'scheduled-exports.retry',
		],
	];

	/**
	 * Constructor.
	 *
	 * @param ActionAuthService $actionAuth The action authorization service.
	 * @param IAppConfig $appConfig App config, for the version marker.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private ActionAuthService $actionAuth,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Repair-step name.
	 *
	 * @return string
	 *
	 * @spec openspec/architecture/adr-023-action-authorization.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Apply the non-admin action-authorization baseline (ADR-023)';
	}//end getName()

	/**
	 * Broaden pristine admin-only entries to the shipped baseline.
	 *
	 * @param IOutput $output Repair output channel.
	 *
	 * @return void
	 *
	 * @spec openspec/architecture/adr-023-action-authorization.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$applied = $this->appConfig->getValueInt(
			Application::APP_ID,
			self::VERSION_KEY,
			0
		);
		if ($applied >= self::BASELINE_VERSION) {
			$output->info($this->alreadyAppliedLine(applied: $applied));
			return;
		}

		$seed     = $this->readSeedActions();
		$baseline = $this->readBaseline(actions: $seed);
		if (count($baseline) === 0) {
			$this->reportUnreadableSeed(output: $output);
			return;
		}

		$merge = $this->mergeBaseline(
			matrix: $this->actionAuth->getMatrix(),
			baseline: $this->baselineSince(applied: $applied, baseline: $baseline)
		);
		$fill  = $this->fillMissing(applied: $applied, matrix: $merge['matrix'], seed: $seed);
		if (($merge['broadened'] + $fill['added']) > 0
			&& $this->writeMatrix(output: $output, matrix: $fill['matrix']) === false
		) {
			return;
		}

		// Write the marker LAST and only on a successful pass, so a failed
		// write is retried on the next upgrade instead of being recorded
		// as done.
		$this->appConfig->setValueInt(
			Application::APP_ID,
			self::VERSION_KEY,
			self::BASELINE_VERSION
		);

		$output->info(
			$this->summaryLine(broadened: $merge['broadened'], preserved: $merge['preserved'], added: $fill['added'])
		);
	}//end run()

	/**
	 * The line reported when the baseline was applied before.
	 *
	 * @param int $applied The stored baseline version.
	 *
	 * @return string
	 */
	private function alreadyAppliedLine(int $applied): string {
		return sprintf(
			'Action baseline v%d already applied — nothing to do.',
			$applied
		);
	}//end alreadyAppliedLine()

	/**
	 * Report and log a seed file that is unreadable or declares no baseline.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 */
	private function reportUnreadableSeed(IOutput $output): void {
		$output->warning(
			'actions.seed.json unreadable or declares no baseline actions — matrix left unchanged.'
		);
		$this->logger->warning(
			'[launchpad] ADR-023 baseline seed unreadable at ' . self::SEED_PATH
		);
	}//end reportUnreadableSeed()

	/**
	 * Lay the baseline over the matrix.
	 *
	 * Only entries that still hold the pristine admin-only default (or that
	 * predate this action existing at all) are broadened. Anything else is
	 * an admin decision and stays put.
	 *
	 * @param array<string, string[]> $matrix   The current matrix.
	 * @param array<string, string[]> $baseline The baseline actions to apply.
	 *
	 * @return array{matrix: array<string, string[]>, broadened: int, preserved: int}
	 */
	private function mergeBaseline(array $matrix, array $baseline): array {
		$broadened = 0;
		$preserved = 0;

		foreach ($baseline as $action => $groups) {
			$current = ($matrix[$action] ?? null);
			if ($current !== null && $current !== ['admin']) {
				$preserved++;
				continue;
			}

			$matrix[$action] = $groups;
			$broadened++;
		}

		return ['matrix' => $matrix, 'broadened' => $broadened, 'preserved' => $preserved];
	}//end mergeBaseline()

	/**
	 * Store the merged matrix; a failed write is reported and logged.
	 *
	 * @param IOutput                 $output The repair output.
	 * @param array<string, string[]> $matrix The merged matrix.
	 *
	 * @return bool Whether the matrix was written.
	 */
	private function writeMatrix(IOutput $output, array $matrix): bool {
		try {
			$this->actionAuth->setMatrix(matrix: $matrix);
		} catch (\JsonException $e) {
			$output->warning('Failed to write matrix: ' . $e->getMessage());
			$this->logger->error(
				'[launchpad] ADR-023 baseline write failed: ' . $e->getMessage()
			);
			return false;
		}

		return true;
	}//end writeMatrix()

	/**
	 * The line reported after a successful pass.
	 *
	 * @param int $broadened Actions broadened to the baseline.
	 * @param int $preserved Admin-customized entries left as they were.
	 * @param int $added     Missing actions added from the seed.
	 *
	 * @return string
	 */
	private function summaryLine(int $broadened, int $preserved, int $added): string {
		$preservedSuffix = 'ies';
		if ($preserved === 1) {
			$preservedSuffix = 'y';
		}

		return sprintf(
			'Action baseline v%d applied: %d action(s) broadened to the non-admin baseline, '
			. '%d admin-customized entr%s preserved, %d missing action(s) added from the seed.',
			self::BASELINE_VERSION,
			$broadened,
			$preserved,
			$preservedSuffix,
			$added
		);
	}//end summaryLine()

	/**
	 * Add the seed entries later fill revisions name that the matrix lacks.
	 *
	 * Only absent keys are written, with the groups the seed gives them; an
	 * existing entry is never changed, whatever it holds.
	 *
	 * @param int                     $applied The revision already applied.
	 * @param array<string, string[]> $matrix  The matrix after the baseline merge.
	 * @param array<mixed>            $seed    The raw seed `actions` map.
	 *
	 * @return array{matrix: array<string, string[]>, added: int}
	 */
	private function fillMissing(int $applied, array $matrix, array $seed): array {
		$added = 0;
		foreach (self::REVISION_FILLS as $revision => $actions) {
			if ($revision <= $applied) {
				continue;
			}

			foreach ($actions as $action) {
				$groups = ($seed[$action] ?? null);
				if (array_key_exists($action, $matrix) === true || is_array($groups) === false) {
					continue;
				}

				$matrix[$action] = $this->normaliseGroups(groups: $groups);
				$added++;
			}
		}

		return ['matrix' => $matrix, 'added' => $added];
	}//end fillMissing()

	/**
	 * Narrow the baseline to what an instance at `$applied` has not had yet.
	 *
	 * A fresh instance (revision 0) takes the whole baseline. An instance at
	 * an earlier revision takes only the actions later revisions added.
	 *
	 * @param int                               $applied  The revision already applied.
	 * @param array<string, array<int, string>> $baseline The full baseline.
	 *
	 * @return array<string, array<int, string>> The part still to apply.
	 */
	private function baselineSince(int $applied, array $baseline): array {
		if ($applied === 0) {
			return $baseline;
		}

		$added = [];
		foreach (self::REVISION_ADDITIONS as $revision => $actions) {
			if ($revision > $applied) {
				$added = array_merge($added, $actions);
			}
		}

		return array_intersect_key($baseline, array_flip($added));
	}//end baselineSince()

	/**
	 * Read the baseline entries from the shipped seed.
	 *
	 * The baseline is exactly the set of seed entries carrying the
	 * {@see ActionAuthService::GROUP_ALL_USERS} sentinel — keeping the seed
	 * file the single source of truth means an install and an upgrade can
	 * never disagree about what "the baseline" is.
	 *
	 * @param array<mixed> $actions The raw seed `actions` map.
	 *
	 * @return array<string, array<int, string>> Map of action => allowed groups.
	 */
	private function readBaseline(array $actions): array {
		$baseline = [];
		foreach ($actions as $action => $groups) {
			if (is_string($action) === false || is_array($groups) === false) {
				continue;
			}

			if (in_array(ActionAuthService::GROUP_ALL_USERS, $groups, true) === false) {
				continue;
			}

			$baseline[$action] = $this->normaliseGroups(groups: $groups);
		}

		return $baseline;
	}//end readBaseline()

	/**
	 * Read and decode the `actions` map out of the seed file.
	 *
	 * A missing, unreadable or malformed seed yields an empty map so the
	 * repair step degrades to a no-op rather than aborting the upgrade.
	 *
	 * @return array<mixed> The raw `actions` map, or an empty array.
	 */
	private function readSeedActions(): array {
		if (file_exists(self::SEED_PATH) === false) {
			return [];
		}

		$raw = file_get_contents(self::SEED_PATH);
		if ($raw === false) {
			return [];
		}

		try {
			$parsed = json_decode($raw, associative: true, depth: 512, flags: JSON_THROW_ON_ERROR);
		} catch (\JsonException $e) {
			$this->logger->error(
				'[launchpad] ADR-023 baseline seed malformed: ' . $e->getMessage()
			);
			return [];
		}

		$actions = ($parsed['actions'] ?? null);
		if (is_array($actions) === false) {
			return [];
		}

		return $actions;
	}//end readSeedActions()

	/**
	 * Reduce a seed group list to unique, non-empty strings.
	 *
	 * @param array<mixed> $groups The raw group list from the seed file.
	 *
	 * @return array<int, string> The cleaned, de-duplicated group list.
	 */
	private function normaliseGroups(array $groups): array {
		$clean = [];
		foreach ($groups as $group) {
			if (is_string($group) === true && $group !== '') {
				$clean[] = $group;
			}
		}

		return array_values(array_unique($clean));
	}//end normaliseGroups()
}//end class
