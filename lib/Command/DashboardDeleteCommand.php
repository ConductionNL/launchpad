<?php

/**
 * DashboardDeleteCommand
 *
 * `launchpad:dashboard:delete <uuid> [--cascade]` — delete a dashboard
 * by UUID. Refuses when children exist unless `--cascade` is set.
 * Confirms unless `--no-interaction` is supplied (REQ-CLI-002,
 * REQ-CLI-003).
 *
 * @category  Command
 * @package   OCA\LaunchPad\Command
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Command;

use DateTimeImmutable;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Event\DashboardDeletedEvent;
use OCA\LaunchPad\Kernel\Contracts\CommandServiceInterface;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUserSession;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `launchpad:dashboard:delete` console command.
 */
class DashboardDeleteCommand extends CommandBase {
	/**
	 * The error reported when the user answers no to the confirmation.
	 */
	private const ABORTED_ERROR = [
		'exitCode' => CommandServiceInterface::EXIT_INVALID_ARGS,
		'code'     => 'ABORTED',
		'message'  => 'Deletion aborted by user.',
	];

	/**
	 * Constructor.
	 *
	 * @param CommandServiceInterface        $commandService Shared CLI helper.
	 * @param IUserSession          $userSession Caller resolution.
	 * @param DeleteCommandStores   $stores The mappers and tree service.
	 * @param IEventDispatcher|null $eventDispatcher Event dispatcher for DashboardDeletedEvent (SB1 fix, REQ-CSC-001).
	 */
	public function __construct(
		CommandServiceInterface $commandService,
		IUserSession $userSession,
		private readonly DeleteCommandStores $stores,
		private readonly ?IEventDispatcher $eventDispatcher = null,
	) {
		parent::__construct(commandService: $commandService, userSession: $userSession);
	}//end __construct()

	/**
	 * Wire command name, description, and per-command options.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cli-commands/spec.md
	 */
	#[\Override]
	protected function configureCommand(): void {
		$this->setName(name: 'launchpad:dashboard:delete')
			->setDescription(description: 'Delete a dashboard by UUID.')
			->setHelp(
				help: implode(
					separator: "\n",
					array: [
						'Delete a dashboard. Refuses when children exist unless --cascade is set.',
						'',
						'Examples:',
						'  php occ launchpad:dashboard:delete a1b2c3d4-... --no-interaction',
						'  php occ launchpad:dashboard:delete a1b2c3d4-... --cascade --no-interaction',
					]
				)
			)
			->addArgument(
				name: 'uuid',
				mode: InputArgument::REQUIRED,
				description: 'Dashboard UUID to delete.'
			)
			->addOption(
				name: 'cascade',
				shortcut: null,
				mode: InputOption::VALUE_NONE,
				description: 'Recursively delete child dashboards as well.'
			);
	}//end configureCommand()

	/**
	 * Execute the deletion.
	 *
	 * @param InputInterface $input CLI input.
	 * @param OutputInterface $output CLI output.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/cli-commands/spec.md
	 */
	#[\Override]
	protected function handle(InputInterface $input, OutputInterface $output): int {
		$uuid = (string)$input->getArgument(name: 'uuid');

		try {
			$dashboard = $this->stores->dashboardMapper->findByUuid(uuid: $uuid);
		} catch (DoesNotExistException) {
			return $this->emitDashboardNotFound(input: $input, output: $output, uuid: $uuid);
		}

		return $this->deleteDashboard(input: $input, output: $output, dashboard: $dashboard);
	}//end handle()

	/**
	 * Delete a dashboard that exists: refuse when it has children and --cascade is not set,
	 * ask for confirmation, then delete and report.
	 *
	 * @param InputInterface  $input     Console input.
	 * @param OutputInterface $output    Console output.
	 * @param Dashboard       $dashboard The dashboard the uuid argument names.
	 *
	 * @return int The exit code.
	 *
	 * @spec openspec/specs/cli-commands/spec.md
	 */
	private function deleteDashboard(InputInterface $input, OutputInterface $output, Dashboard $dashboard): int {
		$uuid       = (string)$input->getArgument(name: 'uuid');
		$cascade    = (bool)$input->getOption(name: 'cascade');
		$childCount = $this->stores->dashboardMapper->countChildrenByParent(parentUuid: $uuid);
		if ($childCount > 0 && $cascade === false) {
			return $this->emitError(input: $input, output: $output, error: $this->childrenExistError(uuid: $uuid, childCount: $childCount));
		}

		if ($this->confirmDeletion(input: $input, output: $output, dashboard: $dashboard, uuid: $uuid) === false) {
			return $this->emitError(input: $input, output: $output, error: self::ABORTED_ERROR);
		}

		$this->applyDeletion(dashboard: $dashboard, uuid: $uuid, cascade: $cascade);
		$human = 'Deleted dashboard ' . $uuid . $this->descendantsNote(cascade: $cascade, childCount: $childCount);
		$this->emitSuccess(input: $input, output: $output, data: ['uuid' => $uuid, 'cascade' => $cascade, 'childCount' => $childCount], human: $human);

		return CommandServiceInterface::EXIT_SUCCESS;
	}//end deleteDashboard()

	/**
	 * The refusal for a dashboard with children when --cascade is not given.
	 *
	 * @param string $uuid       The dashboard UUID.
	 * @param int    $childCount Its direct child count.
	 *
	 * @return array<string, mixed> The error for {@see CommandBase::emitError()}.
	 */
	private function childrenExistError(string $uuid, int $childCount): array {
		return [
			'exitCode' => CommandServiceInterface::EXIT_INVALID_ARGS,
			'code'     => 'CHILDREN_EXIST',
			'message'  => 'Use --cascade to also delete child dashboards',
			'context'  => ['uuid' => $uuid, 'childCount' => $childCount],
		];
	}//end childrenExistError()

	/**
	 * The " and N descendant(s)" suffix of the success line for a cascading delete.
	 *
	 * @param bool $cascade    Whether --cascade was given.
	 * @param int  $childCount The direct child count.
	 *
	 * @return string The suffix, or ''.
	 */
	private function descendantsNote(bool $cascade, int $childCount): string {
		if ($cascade === true) {
			return ' and ' . $childCount . ' descendant(s)';
		}

		return '';
	}//end descendantsNote()

	/**
	 * Ask the operator to confirm the deletion.
	 *
	 * The prompt is skipped entirely — and the deletion allowed — when
	 * `--no-interaction` was supplied or the caller asked for JSON
	 * output, because neither mode can service a terminal question.
	 *
	 * @param InputInterface $input CLI input.
	 * @param OutputInterface $output CLI output.
	 * @param Dashboard $dashboard The dashboard being deleted (its
	 *                             name appears in the prompt).
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return bool True when the deletion may proceed.
	 */
	private function confirmDeletion(
		InputInterface $input,
		OutputInterface $output,
		Dashboard $dashboard,
		string $uuid,
	): bool {
		if ($this->isNoInteraction(input: $input) === true
			|| $this->isJson(input: $input) === true
		) {
			return true;
		}

		return $this->confirm(
			console: ['input' => $input, 'output' => $output],
			question: sprintf(
				'Delete dashboard "%s" (%s)? [y/N] ',
				(string)$dashboard->getName(),
				$uuid
			)
		);
	}//end confirmDeletion()

	/**
	 * Delete the dashboard, honouring the `--cascade` flag.
	 *
	 * The cascading path delegates to
	 * {@see DashboardTreeService::deleteSubtree()}, which removes the
	 * descendants and dispatches its own events. The non-cascading path
	 * removes this dashboard's widget placements, deletes the row, and
	 * dispatches {@see DashboardDeletedEvent} itself.
	 *
	 * @param Dashboard $dashboard The dashboard to delete.
	 * @param string $uuid The dashboard UUID.
	 * @param bool $cascade Whether `--cascade` was supplied.
	 *
	 * @return void
	 */
	private function applyDeletion(
		Dashboard $dashboard,
		string $uuid,
		bool $cascade,
	): void {
		if ($cascade === true) {
			$this->stores->treeService->deleteSubtree(dashboard: $dashboard);
			return;
		}

		$this->deleteLeaf(dashboard: $dashboard, uuid: $uuid);
	}//end applyDeletion()

	/**
	 * Delete one dashboard without its subtree: its widget placements, the
	 * row, then the {@see DashboardDeletedEvent} for cascade cleanup.
	 *
	 * @param Dashboard $dashboard The dashboard to delete.
	 * @param string    $uuid      The dashboard UUID.
	 *
	 * @return void
	 */
	private function deleteLeaf(Dashboard $dashboard, string $uuid): void {
		$this->stores->placementMapper->deleteByDashboardId(dashboardId: (int)$dashboard->getId());
		$this->stores->dashboardMapper->delete(entity: $dashboard);

		// SB1 fix: dispatch DashboardDeletedEvent for cascade cleanup
		// (REQ-CSC-001).
		if ($this->eventDispatcher === null || $uuid === '') {
			return;
		}

		$this->eventDispatcher->dispatchTyped(
			new DashboardDeletedEvent(
				dashboardUuid: $uuid,
				ownerUserId:   (string)($dashboard->getUserId() ?? ''),
				type:          (string)($dashboard->getType() ?? Dashboard::TYPE_USER),
				deletedAt:     new DateTimeImmutable(),
				dashboardId:   (int)$dashboard->getId()
			)
		);
	}//end deleteLeaf()
}//end class
